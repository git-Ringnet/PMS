<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Template;
use App\Services\Reports\ReportSpreadsheetExportService;
use DOMDocument;
use DOMElement;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Shared\Html as WordHtml;
use PhpOffice\PhpWord\Writer\Word2007;

/**
 * Dòng 444: xuất mẫu in của đăng ký (xác nhận đặt phòng, phiếu đăng ký, bảng kê, phiếu thu)
 * ra PDF / Excel / Word như màn báo cáo. Giao diện gửi lên HTML của tờ in đang xem
 * (đã gắn style trực tiếp) và tên file = tên mẫu + BK + số BK.
 */
class BookingPrintExportController extends Controller
{
    private const MIME = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public function __construct(private readonly ReportSpreadsheetExportService $spreadsheetExporter) {}

    public function export(Request $request)
    {
        $validated = $request->validate([
            'html' => 'required|string|max:6000000',
            'format' => 'required|in:pdf,xlsx,docx',
            'file_name' => 'nullable|string|max:200',
            'template_name' => 'nullable|string|max:200',
        ]);

        $format = $validated['format'];
        $fileName = $this->safeFileName($validated['file_name'] ?? '').'.'.$format;
        $template = new Template([
            'name' => $validated['template_name'] ?? 'Mẫu in',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_left' => 10,
            'margin_right' => 10,
        ]);
        $html = $this->document($validated['html']);

        try {
            $content = match ($format) {
                'pdf' => $this->pdf($html),
                'xlsx' => $this->spreadsheet($template, $html),
                'docx' => $this->word($template, $html),
            };
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['success' => false, 'message' => 'Không thể xuất file mẫu in.'], 422);
        }

        return response()->streamDownload(fn () => print($content), $fileName, ['Content-Type' => self::MIME[$format]]);
    }

    private function safeFileName(string $name): string
    {
        // Bỏ ký tự đường dẫn / ký tự không hợp lệ trong tên file, giữ chữ có dấu
        $name = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '_', $name) ?? '';
        $name = preg_replace('/\.{2,}/', '.', $name) ?? '';
        $name = trim($name, " ._");

        return $name !== '' ? Str::limit($name, 150, '') : 'Mau_in';
    }

    private function document(string $html): string
    {
        $style = '<style>body{font-family:"DejaVu Sans",sans-serif;font-size:10px;} table{border-collapse:collapse;} img{max-height:65px;}</style>';

        return '<!DOCTYPE html><html><head><meta charset="UTF-8">'.$style.'</head><body>'.$html.'</body></html>';
    }

    private function pdf(string $html): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    private function spreadsheet(Template $template, string $html): string
    {
        $spreadsheet = $this->spreadsheetExporter->build($template, $html);
        ob_start();
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');

        return (string) ob_get_clean();
    }

    private function word(Template $template, string $html): string
    {
        $word = new PhpWord();
        $section = $word->addSection([
            'pageSizeW' => Converter::cmToTwip(21),
            'pageSizeH' => Converter::cmToTwip(29.7),
            'marginTop' => Converter::cmToTwip(1),
            'marginBottom' => Converter::cmToTwip(1),
            'marginLeft' => Converter::cmToTwip(1),
            'marginRight' => Converter::cmToTwip(1),
        ]);
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(9);

        try {
            WordHtml::addHtml($section, $this->wordBody($html, true), false, false);
        } catch (\Throwable $exception) {
            // Ảnh (logo) không đọc được thì xuất bản không ảnh, không chặn cả file
            report($exception);
            $section = $word->addSection();
            WordHtml::addHtml($section, $this->wordBody($html, false), false, false);
        }

        ob_start();
        (new Word2007($word))->save('php://output');

        return (string) ob_get_clean();
    }

    /** PhpWord đọc HTML theo XML: chuẩn hóa thẻ (br, img...) và bỏ thẻ không hỗ trợ. */
    private function wordBody(string $html, bool $keepImages): string
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach (['script', 'style', 'svg', 'button', 'input', 'select'] as $tag) {
            foreach (iterator_to_array($document->getElementsByTagName($tag)) as $node) $node->parentNode?->removeChild($node);
        }
        foreach (iterator_to_array($document->getElementsByTagName('img')) as $img) {
            if (! $keepImages || ! str_starts_with((string) $img->getAttribute('src'), 'data:image/')) $img->parentNode?->removeChild($img);
        }

        $body = $document->getElementsByTagName('body')->item(0);
        $xml = '';
        if ($body instanceof DOMElement) {
            foreach ($body->childNodes as $child) $xml .= $document->saveXML($child);
        }

        return $xml;
    }
}
