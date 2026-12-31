<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TemplateResource;
use App\Models\ReportDefinition;
use App\Models\Template;
use App\Models\TemplateVersion;
use App\Support\TemplateLogText;
use App\Services\Reports\ReportDataExecutorService;
use App\Services\Reports\ReportDatasetEnricher;
use App\Services\TemplateRendererService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TemplateController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // Order by group, then default templates first, then by name
        $templates = Template::with(['reportDataSource', 'reportDefinitions'])->orderBy('group')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => TemplateResource::collection($templates),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'group' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'report' => 'nullable|string|max:255',
            'report_data_source_id' => 'nullable|exists:report_data_sources,id',
            'parameter_defaults' => 'nullable|array',
            'page_size' => 'nullable|string|max:50',
            'page_orientation' => 'nullable|string|max:50',
            'margin_top' => 'nullable|integer|min:0',
            'margin_bottom' => 'nullable|integer|min:0',
            'margin_left' => 'nullable|integer|min:0',
            'margin_right' => 'nullable|integer|min:0',
            'content_json' => 'nullable|array',
            'content_html' => 'nullable|string',
            'css' => 'nullable|string',
        ]);

        // Default values for a banded template if none provided
        if (empty($validated['content_json'])) {
            $validated['content_json'] = [
                'header' => [
                    ['id' => 'h1', 'type' => 'text', 'content' => 'MẪU IN KHÁCH SẠN', 'style' => ['textAlign' => 'center', 'fontSize' => '22px', 'fontWeight' => 'bold', 'marginBottom' => '15px', 'whiteSpace' => 'pre-wrap']],
                ],
                'detail' => [
                    ['id' => 'd1', 'type' => 'text', 'content' => 'Chi tiết giao dịch...', 'style' => ['whiteSpace' => 'pre-wrap']],
                ],
                'footer' => [
                    ['id' => 'f1', 'type' => 'text', 'content' => "Người lập phiếu\n\n\nLễ tân", 'style' => ['textAlign' => 'right', 'fontWeight' => 'bold', 'whiteSpace' => 'pre-wrap']],
                ],
            ];

            // Build a very simple default HTML matching the json
            $validated['content_html'] = '<div id="h1" style="text-align: center; font-size: 22px; font-weight: bold; margin-bottom: 15px; white-space: pre-wrap;">MẪU IN KHÁCH SẠN</div>'
                .'<div id="d1" style="white-space: pre-wrap;">Chi tiết giao dịch...</div>'
                .'<div id="f1" style="text-align: right; font-weight: bold; white-space: pre-wrap;">Người lập phiếu'."\n\n\n".'Lễ tân</div>';
        }

        return DB::transaction(function () use ($validated) {
            $template = Template::create($validated);

            // Check if it's the first template in the group, set as default if so
            $groupCount = Template::where('group', $template->group)->count();
            if ($groupCount === 1) {
                $template->update(['is_default' => true]);
            }

            // Create initial version 1.0 record
            TemplateVersion::create([
                'template_id' => $template->id,
                'report_data_source_id' => $template->report_data_source_id,
                'parameter_defaults' => $template->parameter_defaults,
                'page_size' => $template->page_size,
                'page_orientation' => $template->page_orientation,
                'margin_top' => $template->margin_top,
                'margin_bottom' => $template->margin_bottom,
                'margin_left' => $template->margin_left,
                'margin_right' => $template->margin_right,
                'version' => '1.0',
                'content_json' => $template->content_json,
                'content_html' => $template->content_html,
                'css' => $template->css,
                'note' => 'Khởi tạo mẫu biểu',
                'updated_by' => auth()->id(),
            ]);

            TemplateLogText::record('Add', '* Thêm mới mẫu in: '.TemplateLogText::name($template).' - Phiên bản: 1.0', $template);

            return response()->json([
                'success' => true,
                'data' => new TemplateResource($template),
            ], 201);
        });
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $template = Template::with(['reportDataSource', 'reportDefinitions'])->find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new TemplateResource($template),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $template = Template::find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        $validated = $request->validate([
            'group' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'report' => 'nullable|string|max:255',
            'report_data_source_id' => 'nullable|exists:report_data_sources,id',
            'parameter_defaults' => 'nullable|array',
            'page_size' => 'nullable|string|max:50',
            'page_orientation' => 'nullable|string|max:50',
            'margin_top' => 'nullable|integer|min:0',
            'margin_bottom' => 'nullable|integer|min:0',
            'margin_left' => 'nullable|integer|min:0',
            'margin_right' => 'nullable|integer|min:0',
            'content_json' => 'nullable|array',
            'content_html' => 'nullable|string',
            'css' => 'nullable|string',
            'note' => 'nullable|string|max:255', // Note for version change
            'save_mode' => 'nullable|in:draft,version',
        ]);

        return DB::transaction(function () use ($validated, $template) {
            // Check if editor content actually changed
            $contentChanged = false;

            // Compare normalized JSON arrays, strings, and scalar types to avoid false version bumps.
            $oldJson = $this->canonicalJson($template->content_json ?? []);
            $newJson = $this->canonicalJson($validated['content_json'] ?? []);
            $oldParams = $this->canonicalJson($template->parameter_defaults ?? []);
            $newParams = $this->canonicalJson($validated['parameter_defaults'] ?? []);
            $oldSourceId = $template->report_data_source_id !== null ? (int) $template->report_data_source_id : null;
            $newSourceId = isset($validated['report_data_source_id']) && $validated['report_data_source_id'] !== ''
                ? (int) $validated['report_data_source_id']
                : null;

            if ($oldJson !== $newJson ||
                (string) ($template->content_html ?? '') !== (string) ($validated['content_html'] ?? '') ||
                (string) ($template->css ?? '') !== (string) ($validated['css'] ?? '') ||
                (string) ($template->page_size ?? 'A4') !== (string) ($validated['page_size'] ?? 'A4') ||
                (string) ($template->page_orientation ?? 'portrait') !== (string) ($validated['page_orientation'] ?? 'portrait') ||
                (int) ($template->margin_top ?? 10) !== (int) ($validated['margin_top'] ?? 10) ||
                (int) ($template->margin_bottom ?? 10) !== (int) ($validated['margin_bottom'] ?? 10) ||
                (int) ($template->margin_left ?? 10) !== (int) ($validated['margin_left'] ?? 10) ||
                (int) ($template->margin_right ?? 10) !== (int) ($validated['margin_right'] ?? 10) ||
                $oldSourceId !== $newSourceId ||
                $oldParams !== $newParams
            ) {
                $contentChanged = true;
            }

            $createVersion = $contentChanged && ($validated['save_mode'] ?? 'version') === 'version';

            if ($createVersion) {
                // Increment version (e.g. 1.0 -> 1.1)
                $currentVer = (float) $template->version;
                $nextVer = number_format($currentVer + 0.1, 1);
                $validated['version'] = (string) $nextVer;
            }

            $before = clone $template;
            $template->update(collect($validated)->except(['note', 'save_mode'])->all());

            if ($createVersion) {
                // Save new version entry
                TemplateVersion::create([
                    'template_id' => $template->id,
                    'report_data_source_id' => $template->report_data_source_id,
                    'parameter_defaults' => $template->parameter_defaults,
                    'page_size' => $template->page_size,
                    'page_orientation' => $template->page_orientation,
                    'margin_top' => $template->margin_top,
                    'margin_bottom' => $template->margin_bottom,
                    'margin_left' => $template->margin_left,
                    'margin_right' => $template->margin_right,
                    'version' => $template->version,
                    'content_json' => $template->content_json,
                    'content_html' => $template->content_html,
                    'css' => $template->css,
                    'note' => $validated['note'] ?? 'Cập nhật mẫu biểu',
                    'updated_by' => auth()->id(),
                ]);
            }

            $changes = TemplateLogText::changes($before, $template);
            $version = $createVersion ? "{$before->version} -> {$template->version}" : $template->version;
            TemplateLogText::record('Modify', '* Cập nhật mẫu in: '.TemplateLogText::name($template)." - Phiên bản: {$version}"
                .' - Thay đổi: '.($changes ? implode(', ', $changes) : 'Không có'), $template);

            return response()->json([
                'success' => true,
                'data' => new TemplateResource($template),
            ]);
        });
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $template = Template::find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        if ($template->printTemplateSlots()->exists() || $template->reportDefinitions()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể xóa thiết kế đang được Mẫu in hoặc Danh mục báo cáo sử dụng.',
            ], 409);
        }

        $template->delete();
        TemplateLogText::record('Cancel', '* Xóa mẫu in: '.TemplateLogText::name($template)." - Phiên bản: {$template->version}", $template);

        return response()->json([
            'success' => true,
            'message' => 'Xóa mẫu biểu thành công',
        ]);
    }

    /**
     * Duplicate a template.
     */
    public function duplicate($id)
    {
        $template = Template::find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        return DB::transaction(function () use ($template) {
            $newTemplate = $template->replicate();
            $newTemplate->name = $template->name.' - Sao chép';
            $newTemplate->is_default = false;
            $newTemplate->version = '1.0';
            $newTemplate->save();

            // Create initial version
            TemplateVersion::create([
                'template_id' => $newTemplate->id,
                'report_data_source_id' => $newTemplate->report_data_source_id,
                'parameter_defaults' => $newTemplate->parameter_defaults,
                'page_size' => $newTemplate->page_size,
                'page_orientation' => $newTemplate->page_orientation,
                'margin_top' => $newTemplate->margin_top,
                'margin_bottom' => $newTemplate->margin_bottom,
                'margin_left' => $newTemplate->margin_left,
                'margin_right' => $newTemplate->margin_right,
                'version' => '1.0',
                'content_json' => $newTemplate->content_json,
                'content_html' => $newTemplate->content_html,
                'css' => $newTemplate->css,
                'note' => 'Bản sao từ mẫu '.$template->name,
                'updated_by' => auth()->id(),
            ]);

            TemplateLogText::record('Add', "* Sao chép mẫu in: {$template->name} -> {$newTemplate->name} - Nhóm: {$newTemplate->group}", $newTemplate);

            return response()->json([
                'success' => true,
                'message' => 'Sao chép mẫu biểu thành công',
                'data' => new TemplateResource($newTemplate),
            ]);
        });
    }

    /**
     * Set template as default for its group.
     */
    public function makeDefault($id)
    {
        $template = Template::find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        return DB::transaction(function () use ($template) {
            // Set all templates in the same group to is_default = false
            Template::where('group', $template->group)
                ->where('id', '!=', $template->id)
                ->update(['is_default' => false]);

            $template->update(['is_default' => true]);
            TemplateLogText::record('Modify', '* Đặt mẫu in mặc định: '.TemplateLogText::name($template), $template);

            return response()->json([
                'success' => true,
                'message' => 'Kích hoạt mẫu mặc định thành công',
                'data' => new TemplateResource($template),
            ]);
        });
    }

    /**
     * Remove default status from a template in its group.
     */
    public function removeDefault($id)
    {
        $template = Template::find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        if (! $template->is_default) {
            return response()->json([
                'success' => false,
                'message' => 'Mẫu biểu này hiện không phải mặc định.',
            ], 400);
        }

        $template->update(['is_default' => false]);
        TemplateLogText::record('Modify', '* Hủy mẫu in mặc định: '.TemplateLogText::name($template), $template);

        return response()->json([
            'success' => true,
            'message' => 'Đã hủy mẫu mặc định thành công',
            'data' => new TemplateResource($template->fresh()),
        ]);
    }

    /**
     * Retrieve the version history for a template.
     */
    public function versions($id)
    {
        $template = Template::find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        $versions = $template->versions()->with('updater:id,name')->get();

        return response()->json([
            'success' => true,
            'data' => $versions,
        ]);
    }

    /**
     * Rollback the template to a historical version.
     */
    public function rollback(Request $request, $id)
    {
        $template = Template::find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        $request->validate([
            'version_id' => 'required|exists:template_versions,id',
        ]);

        $version = TemplateVersion::where('template_id', $template->id)
            ->where('id', $request->version_id)
            ->first();

        if (! $version) {
            return response()->json(['message' => 'Version not found for this template'], 404);
        }

        return DB::transaction(function () use ($template, $version) {
            // Increment major version or compute rollback version
            $currentVer = (float) $template->version;
            $nextVer = number_format($currentVer + 1.0, 1); // Rollback increments major version

            $restoreData = [
                'content_json' => $version->content_json,
                'content_html' => $version->content_html,
                'css' => $version->css,
                'report_data_source_id' => $version->report_data_source_id,
                'parameter_defaults' => $version->parameter_defaults,
                'version' => (string) $nextVer,
            ];
            foreach (['page_size', 'page_orientation', 'margin_top', 'margin_bottom', 'margin_left', 'margin_right'] as $field) {
                if ($version->{$field} !== null) {
                    $restoreData[$field] = $version->{$field};
                }
            }

            $template->update($restoreData);

            // Save new version entry for the rollback action itself
            TemplateVersion::create([
                'template_id' => $template->id,
                'report_data_source_id' => $template->report_data_source_id,
                'parameter_defaults' => $template->parameter_defaults,
                'page_size' => $template->page_size,
                'page_orientation' => $template->page_orientation,
                'margin_top' => $template->margin_top,
                'margin_bottom' => $template->margin_bottom,
                'margin_left' => $template->margin_left,
                'margin_right' => $template->margin_right,
                'version' => $template->version,
                'content_json' => $template->content_json,
                'content_html' => $template->content_html,
                'css' => $template->css,
                'note' => 'Khôi phục về phiên bản '.$version->version,
                'updated_by' => auth()->id(),
            ]);

            TemplateLogText::record('Modify', '* Khôi phục mẫu in: '.TemplateLogText::name($template)
                ." về phiên bản {$version->version} - Phiên bản mới: {$template->version}", $template);

            return response()->json([
                'success' => true,
                'message' => 'Khôi phục phiên bản thành công',
                'data' => new TemplateResource($template),
            ]);
        });
    }

    /**
     * Preview the template using mock data.
     */
    public function preview(Request $request, $id)
    {
        $template = Template::find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        $renderer = app(TemplateRendererService::class);
        $mockData = $this->resolvePreviewData($request, $template, $renderer);

        $contentHtml = $request->input('content_html', $template->content_html ?? '');
        $css = $request->input('css', $template->css ?? '');
        $pageSize = $request->input('page_size', $template->page_size);
        $pageOrientation = $request->input('page_orientation', $template->page_orientation);
        $marginTop = $request->input('margin_top', $template->margin_top);
        $marginBottom = $request->input('margin_bottom', $template->margin_bottom);
        $marginLeft = $request->input('margin_left', $template->margin_left);
        $marginRight = $request->input('margin_right', $template->margin_right);

        $html = $renderer->render(
            $contentHtml,
            $css,
            $mockData,
            [
                'page_size' => $pageSize,
                'page_orientation' => $pageOrientation,
                'margin_top' => $marginTop,
                'margin_bottom' => $marginBottom,
                'margin_left' => $marginLeft,
                'margin_right' => $marginRight,
                'translation_scope' => \App\Services\TranslationService::templateScope($template->name),
            ]
        );

        return response()->json([
            'success' => true,
            'html' => $html,
        ]);
    }

    /**
     * Render the template with actual payload data or fallback to mock data.
     */
    public function render(Request $request, $id)
    {
        $template = Template::find($id);
        if (! $template) {
            return response()->json(['message' => 'Template not found'], 404);
        }

        $renderer = app(TemplateRendererService::class);

        // Accept payload directly from frontend, fallback to mock data if empty
        $data = $request->input('data');
        if (empty($data) || ! is_array($data)) {
            $data = $this->resolvePreviewData($request, $template, $renderer);
        }

        $html = $renderer->render(
            $template->content_html ?? '',
            $template->css ?? '',
            $data,
            [
                'page_size' => $template->page_size,
                'page_orientation' => $template->page_orientation,
                'margin_top' => $template->margin_top,
                'margin_bottom' => $template->margin_bottom,
                'margin_left' => $template->margin_left,
                'margin_right' => $template->margin_right,
                'translation_scope' => \App\Services\TranslationService::templateScope($template->name),
            ]
        );

        return response()->json([
            'success' => true,
            'html' => $html,
        ]);
    }

    /**
     * Upload an image to use in templates.
     */
    public function uploadImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:5120', // maximum 5MB
        ], [
            'image.required' => 'Vui lòng chọn một tệp hình ảnh.',
            'image.image' => 'Tệp tải lên phải là hình ảnh.',
            'image.max' => 'Hình ảnh tối đa không quá 5MB.',
        ]);

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $filename = 'template_'.time().'_'.preg_replace('/[^a-zA-Z0-9._-]/', '', $file->getClientOriginalName());
            $file->move(public_path('uploads/templates'), $filename);

            $url = '/uploads/templates/'.$filename;

            return response()->json([
                'success' => true,
                'url' => $url,
                'message' => 'Tải ảnh lên thành công!',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Không tìm thấy tệp tải lên.',
        ], 400);
    }

    private function resolvePreviewData(Request $request, Template $template, TemplateRendererService $renderer): array
    {
        if ($template->report_data_source_id) {
            $source = $template->reportDataSource()->first();
            if ($source) {
                $parameters = $request->input('parameters', $template->parameter_defaults ?? $source->sample_parameters ?? []);

                $data = app(ReportDataExecutorService::class)->executeSource($source, $parameters);
                $reportDefinition = $this->previewReportDefinition($request, $template);

                return $reportDefinition
                    ? app(ReportDatasetEnricher::class)->enrich($reportDefinition, $data)
                    : $data;
            }
        }

        return $renderer->getMockData($template->group, $template->name);
    }

    private function canonicalJson(mixed $value): string
    {
        return json_encode($this->sortRecursive($value), JSON_UNESCAPED_UNICODE) ?: 'null';
    }

    private function sortRecursive(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->sortRecursive($item);
        }

        return $value;
    }

    private function previewReportDefinition(Request $request, Template $template): ?ReportDefinition
    {
        $definitions = $template->reportDefinitions()->with('reportDataSource')->get();
        $requestedCode = (string) $request->input('report_definition_code', '');

        if ($requestedCode !== '') {
            return $definitions->firstWhere('code', $requestedCode);
        }

        return $definitions->first();
    }
}
