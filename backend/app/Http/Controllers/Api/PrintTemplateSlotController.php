<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PrintTemplateSlot;
use App\Models\Template;
use App\Services\Reports\ReportDataExecutorService;
use App\Services\TemplateRendererService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PrintTemplateSlotController extends Controller
{
    public function index()
    {
        return response()->json([
            'success' => true,
            'data' => PrintTemplateSlot::with('template.reportDataSource')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function update(Request $request, PrintTemplateSlot $printTemplateSlot)
    {
        $validated = $request->validate([
            'template_id' => 'nullable|integer|exists:templates,id',
        ]);

        if (! empty($validated['template_id'])) {
            $template = Template::findOrFail($validated['template_id']);
            if ($template->group !== $printTemplateSlot->group) {
                throw ValidationException::withMessages([
                    'template_id' => 'Thiết kế được chọn không thuộc đúng nhóm mẫu in.',
                ]);
            }
        }

        $oldName = $printTemplateSlot->template?->name ?? '(chưa chọn)';
        $printTemplateSlot->update($validated);
        $newName = $printTemplateSlot->load('template')->template?->name ?? '(chưa chọn)';
        \App\Support\TemplateLogText::record('Modify', "* Đổi thiết kế của mẫu in \"{$printTemplateSlot->name}\": {$oldName} -> {$newName}", $printTemplateSlot);

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật thiết kế sử dụng cho mẫu in.',
            'data' => $printTemplateSlot->fresh()->load('template.reportDataSource'),
        ]);
    }

    /** In phiếu thu (biên nhận thu tiền) từ các dòng thanh toán thật của Hóa đơn, theo thiết kế gán cho vị trí PAYMENT_RECEIPT. */
    public function paymentReceipt(Request $request, TemplateRendererService $renderer)
    {
        $validated = $request->validate([
            'payment_ids' => 'required|array|min:1',
            'payment_ids.*' => 'integer',
            'show_price' => 'nullable|boolean',
        ]);
        // Dòng 350: chọn "Không hiện giá" thì phiếu thu không in số tiền và số tiền bằng chữ
        $showPrice = (bool) ($validated['show_price'] ?? true);
        $slot = PrintTemplateSlot::where('code', 'PAYMENT_RECEIPT')->firstOrFail();
        // Chưa gán thiết kế cho vị trí thì dùng mẫu mặc định của nhóm Receipt.
        $template = $slot->template()->first()
            ?: Template::where('group', $slot->group)->where('is_default', true)->first();
        if (! $template) {
            throw ValidationException::withMessages([
                'template_id' => 'Vị trí mẫu in Phiếu thu chưa được chọn thiết kế (Cấu hình > Mẫu in).',
            ]);
        }

        $payments = Payment::with(['booking', 'bookingRoom', 'guest', 'paymentMethod'])
            ->whereIn('id', $validated['payment_ids'])
            ->where('edit_flag', 0)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();
        if ($payments->isEmpty() || $payments->pluck('booking_id')->unique()->count() > 1) {
            throw ValidationException::withMessages([
                'payment_ids' => 'Chỉ in phiếu thu cho các dòng thanh toán còn hiệu lực của cùng một đăng ký.',
            ]);
        }

        $first = $payments->first();
        $booking = $first->booking;
        $total = (float) $payments->sum('amount');
        $mock = $renderer->getMockData($template->group, $template->name);
        $data = [
            'hotel' => $mock['hotel'] ?? [],
            'date' => Carbon::parse($first->date ?: $first->created_at)->format('d/m/Y'),
            'guest_name' => $first->guest?->full_name ?: ($first->guest_display ?: ($booking?->booking_name ?? '')),
            'phone' => $first->guest?->phone ?: ($booking?->contact_phone ?? ''),
            'amount' => $showPrice ? number_format($total, 0, '.', ',') . ' đ' : '',
            'amount_in_words' => $showPrice ? SalesInvoiceController::numberToVietnameseWords($total) : '',
            'content' => $payments->pluck('description')->filter()->unique()->implode('; '),
            'payment_method' => $payments->map(fn (Payment $payment) => $payment->paymentMethod?->name ?: $payment->payment_method_id)->filter()->unique()->implode(', '),
            // Folio phòng ảo không có booking: hiển thị tên phòng ảo thay cho mã booking.
            'booking_code' => $booking?->booking_code ?: ($booking ? 'GAL' . $booking->id : 'PHÒNG ẢO ' . ($first->bookingRoom?->room_number ?? '')),
            'room_no' => $payments->map(fn (Payment $payment) => $payment->bookingRoom?->room_number)->filter()->unique()->implode(', '),
            'phone_no' => $mock['hotel']['phone'] ?? '',
        ];

        return response()->json([
            'success' => true,
            'template' => $template->only(['id', 'name', 'version']),
            'html' => $renderer->render($template->content_html ?? '', $template->css ?? '', $data, [
                'page_size' => $template->page_size,
                'page_orientation' => $template->page_orientation,
                'margin_top' => $template->margin_top,
                'margin_bottom' => $template->margin_bottom,
                'margin_left' => $template->margin_left,
                'margin_right' => $template->margin_right,
                'translation_scope' => \App\Services\TranslationService::templateScope($template->name),
            ]),
        ]);
    }

    public function render(
        Request $request,
        PrintTemplateSlot $printTemplateSlot,
        TemplateRendererService $renderer,
        ReportDataExecutorService $executor
    ) {
        $validated = $request->validate([
            'data' => 'nullable|array',
            'parameters' => 'nullable|array',
            // In nhiều tờ một lần (phiếu ăn sáng, phiếu làm phòng): mỗi phần tử là dữ liệu của một tờ.
            'pages' => 'nullable|array|min:1|max:3000',
            'pages.*' => 'array',
            'columns' => 'nullable|integer|min:1|max:4',
        ]);
        $template = $printTemplateSlot->template()->with('reportDataSource')->first();

        if (! $template) {
            throw ValidationException::withMessages([
                'template_id' => 'Vị trí mẫu in này chưa được chọn thiết kế.',
            ]);
        }

        // Thiết kế trống: báo 422 để màn in dùng mẫu có sẵn, không in ra giấy trắng.
        if (trim((string) $template->content_html) === '') {
            throw ValidationException::withMessages([
                'template_id' => 'Thiết kế được chọn chưa có nội dung.',
            ]);
        }

        if (! empty($validated['pages'])) {
            // Lấy từ request: dữ liệu đã validate 'pages.*' => 'array' không giữ các trường con.
            return response()->json([
                'success' => true,
                'slot' => $printTemplateSlot->only(['id', 'code', 'group', 'name']),
                'template' => $template->only(['id', 'name', 'version']),
                'html' => $this->renderPages($renderer, $template, $request->input('pages'), (int) ($validated['columns'] ?? 1)),
            ]);
        }

        $data = $validated['data'] ?? null;
        if ($data === null && $template->reportDataSource) {
            $data = $executor->executeSource(
                $template->reportDataSource,
                $validated['parameters'] ?? $template->parameter_defaults ?? []
            );
        }

        if ($data === null) {
            $data = $renderer->getMockData($template->group, $template->name);
        }

        return response()->json([
            'success' => true,
            'slot' => $printTemplateSlot->only(['id', 'code', 'group', 'name']),
            'template' => $template->only(['id', 'name', 'version']),
            'html' => $renderer->render(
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
            ),
        ]);
    }

    /** Ghép nhiều tờ cùng một thiết kế: 1 cột thì mỗi tờ một trang, nhiều cột thì xếp lưới. */
    private function renderPages(TemplateRendererService $renderer, Template $template, array $pages, int $columns): string
    {
        $options = $template->only(['page_size', 'page_orientation', 'margin_top', 'margin_bottom', 'margin_left', 'margin_right']);
        $options['translation_scope'] = \App\Services\TranslationService::templateScope($template->name);
        $head = '';
        $bodies = [];
        foreach (array_values($pages) as $page) {
            $document = $renderer->render($template->content_html, $template->css ?? '', $page, $options);
            $start = strpos($document, '<body>') + strlen('<body>');
            $head = $head ?: substr($document, 0, $start);
            $bodies[] = substr($document, $start, strrpos($document, '</body>') - $start);
        }

        $last = count($bodies) - 1;
        $items = array_map(fn (int $index, string $body): string => $columns > 1
            ? '<div style="break-inside:avoid;page-break-inside:avoid;min-width:0">'.$body.'</div>'
            : '<div'.($index < $last ? ' style="break-after:page;page-break-after:always"' : '').'>'.$body.'</div>',
            array_keys($bodies), $bodies);
        $content = implode("\n", $items);
        if ($columns > 1) {
            $content = '<div style="display:grid;grid-template-columns:repeat('.$columns.',minmax(0,1fr));gap:8px">'.$content.'</div>';
        }

        return $head.$content.'</body></html>';
    }
}
