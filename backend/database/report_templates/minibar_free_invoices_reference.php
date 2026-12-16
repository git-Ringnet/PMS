<?php

use App\Services\TemplateRendererService;
use Database\ReportTemplates\HousekeepingInvoiceTemplateBuilder;

require_once __DIR__.'/HousekeepingInvoiceTemplateBuilder.php';

/**
 * Designer-backed reference provider for MINIBAR_FREE_INVOICES (Outlet='MB', free/CL).
 */
return new class
{
    public function definition(): array
    {
        return HousekeepingInvoiceTemplateBuilder::invoiceDefinition('MB', true);
    }

    public function html(): string
    {
        return $this->definition()['content_html'];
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
        return HousekeepingInvoiceTemplateBuilder::prepareInvoiceData('MB', $data);
    }

    public function render(array $data, ?TemplateRendererService $renderer = null): string
    {
        return HousekeepingInvoiceTemplateBuilder::renderWithAdapter('MB', $this->definition(), $data, $renderer, false);
    }
};
