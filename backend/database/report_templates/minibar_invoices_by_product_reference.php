<?php

use App\Services\Reports\DesignerTemplateCompiler;
use App\Services\TemplateRendererService;
use Database\ReportTemplates\HousekeepingInvoiceTemplateBuilder;

require_once __DIR__.'/HousekeepingInvoiceTemplateBuilder.php';

/**
 * Designer-backed reference provider for MINIBAR_INVOICES_BY_PRODUCT (sp_206, Outlet='MB').
 */
return new class
{
    public function definition(): array
    {
        return HousekeepingInvoiceTemplateBuilder::productDefinition('MB');
    }

    public function html(): string
    {
        return $this->definition()['content_html'];
    }

    public function compileHeader(array $header): string
    {
        $html = '<div class="report-header-band">'.PHP_EOL;
        foreach ($header as $block) {
            if (is_array($block)) {
                $html .= DesignerTemplateCompiler::compileBlock($block);
            }
        }

        return $html.'</div>'.PHP_EOL;
    }

    public function headerBlocks(string $prefix, string $title, string $period): array
    {
        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '_', $prefix) ?: 'report';
        $baseStyle = [
            'textAlign' => 'left', 'fontSize' => '13px',
            'paddingTop' => '5px', 'paddingBottom' => '5px',
            'paddingLeft' => '0px', 'paddingRight' => '0px',
            'marginTop' => '10px', 'marginBottom' => '10px',
            'color' => '#1e293b', 'fontWeight' => 'normal',
            'whiteSpace' => 'normal', 'backgroundColor' => '',
            'borderSide' => 'all', 'borderStyle' => 'none',
            'borderWidth' => '0px', 'borderColor' => '#cbd5e1',
            'borderRadius' => '0px',
        ];
        $nestedStyle = [
            'textAlign' => 'left', 'fontSize' => '12px',
            'paddingTop' => '0px', 'paddingBottom' => '0px',
            'paddingLeft' => '0px', 'paddingRight' => '0px',
            'marginTop' => '0px', 'marginBottom' => '0px',
            'color' => '#1e293b', 'fontWeight' => 'normal',
            'whiteSpace' => 'normal', 'backgroundColor' => '',
            'borderSide' => 'all', 'borderStyle' => 'none',
            'borderWidth' => '0px', 'borderColor' => '#cbd5e1',
            'borderRadius' => '0px',
        ];
        $bandStyle = [
            'textAlign' => 'left', 'fontSize' => '13px',
            'paddingTop' => '0px', 'paddingBottom' => '0px',
            'paddingLeft' => '0px', 'paddingRight' => '0px',
            'marginTop' => '0px', 'marginBottom' => '6px',
            'color' => '#1e293b', 'fontWeight' => 'normal',
            'whiteSpace' => 'normal', 'backgroundColor' => '',
            'borderSide' => 'all', 'borderStyle' => 'none',
            'borderWidth' => '0px', 'borderColor' => '#cbd5e1',
            'borderRadius' => '0px',
        ];

        return [
            [
                'id' => $safePrefix.'_header_band',
                'type' => 'columns',
                'style' => $baseStyle,
                'columns' => [
                    [
                        'width' => '30%',
                        'blocks' => [[
                            'id' => $safePrefix.'_logo',
                            'type' => 'text',
                            'content' => '<div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>',
                            'style' => array_merge($nestedStyle, ['fontSize' => '14px', 'marginLeft' => '20px']),
                        ]],
                    ],
                    [
                        'width' => '70%',
                        'blocks' => [[
                            'id' => $safePrefix.'_hotel_information',
                            'type' => 'text',
                            'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>',
                            'style' => array_merge($nestedStyle, ['textAlign' => 'right']),
                        ]],
                    ],
                ],
            ],
            [
                'id' => $safePrefix.'_divider',
                'type' => 'divider',
                'content' => '<hr class="header-divider">',
                'style' => $bandStyle,
            ],
            [
                'id' => $safePrefix.'_title',
                'type' => 'text',
                'content' => $title,
                'style' => array_merge($bandStyle, ['textAlign' => 'center', 'fontSize' => '18px', 'marginBottom' => '0px', 'fontWeight' => 'bold']),
            ],
            [
                'id' => $safePrefix.'_period',
                'type' => 'text',
                'content' => $period,
                'style' => array_merge($bandStyle, ['textAlign' => 'center', 'fontSize' => '12px', 'marginTop' => '4px', 'marginBottom' => '14px']),
            ],
        ];
    }

    public function blocks(): array
    {
        return $this->definition()['content_json'];
    }

    public function contentJson(): array
    {
        return $this->blocks();
    }

    public function css(): string
    {
        return $this->definition()['css'];
    }

    public function prepareData(array $data): array
    {
        return HousekeepingInvoiceTemplateBuilder::prepareProductData($data);
    }

    public function render(array $data, ?TemplateRendererService $renderer = null): string
    {
        return HousekeepingInvoiceTemplateBuilder::renderWithAdapter('MB', $this->definition(), $data, $renderer, true);
    }
};
