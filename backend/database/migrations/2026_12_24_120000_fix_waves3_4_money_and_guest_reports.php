<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHART_BEFORE = '<div class="tr-chart" data-pms-keep-together="1">';

    private const CHART_AFTER = '<div class="tr-chart" data-pms-keep-together="1" data-pms-page-before="1">';

    public function up(): void
    {
        $this->apply(false);
    }

    public function down(): void
    {
        $this->apply(true);
    }

    private function apply(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $procedures = new ReportProcedurePatch;
        $changes = $this->procedureChanges($db, $rollback);
        $procedures->apply($changes, $rollback);
        try {
            $db->transaction(function () use ($db, $rollback): void {
                $this->updateTotalRevenueTemplates($db, $rollback);
            });
        } catch (Throwable $exception) {
            $procedures->apply($changes, ! $rollback);
            throw $exception;
        }
    }

    private function procedureChanges(Connection $db, bool $rollback): array
    {
        $afterSql = <<<'SQL'
          AND COALESCE(p.pack2, '') = 'DPR'
          AND COALESCE(p.pack4, '') NOT IN ('AP', 'PY')
          AND (
              COALESCE(TRIM(p_from_time), '') = ''
              OR COALESCE(TRIM(p_to_time), '') = ''
              OR (
                  LEFT(TRIM(p_from_time), 5) <= LEFT(TRIM(p_to_time), 5)
                  AND LEFT(COALESCE(NULLIF(p.open_time, ''), DATE_FORMAT(p.created_at, '%H:%i')), 5)
                      BETWEEN LEFT(TRIM(p_from_time), 5) AND LEFT(TRIM(p_to_time), 5)
              )
              OR (
                  LEFT(TRIM(p_from_time), 5) > LEFT(TRIM(p_to_time), 5)
                  AND (
                      LEFT(COALESCE(NULLIF(p.open_time, ''), DATE_FORMAT(p.created_at, '%H:%i')), 5) >= LEFT(TRIM(p_from_time), 5)
                      OR LEFT(COALESCE(NULLIF(p.open_time, ''), DATE_FORMAT(p.created_at, '%H:%i')), 5) <= LEFT(TRIM(p_to_time), 5)
                  )
              )
          )
SQL;

        $beforeRaw = <<<'SQL'
          AND COALESCE(p.pack2, '') = 'DPR'
          AND (COALESCE(p_shift, '') <> '' OR COALESCE(p_from_time, '') = '' OR COALESCE(p_to_time, '') = '' OR p.open_time BETWEEN p_from_time AND p_to_time)
SQL;

        $beforeMysql8 = <<<'SQL'
          AND COALESCE(p.pack2, '') = 'DPR'
          AND (COALESCE(p_shift, '') <> '' OR COALESCE(p_from_time, '') = '' OR COALESCE(p_to_time, '') = '' OR TIME_FORMAT(p.open_time, '%H:%i') BETWEEN TIME_FORMAT(p_from_time, '%H:%i') AND TIME_FORMAT(p_to_time, '%H:%i'))
SQL;

        $beforeSql = $beforeRaw;
        if (! $rollback) {
            $definition = $db->selectOne('SHOW CREATE PROCEDURE `rpt_deposits_sale`', [], false);
            $current = str_replace("\r\n", "\n", (string) ($definition->{'Create Procedure'} ?? ''));
            if (str_contains($current, $beforeMysql8)) {
                $beforeSql = $beforeMysql8;
            }
        } else {
            $beforeSql = $beforeMysql8;
        }

        return [
            'rpt_deposits_sale' => [[$beforeSql, $afterSql]],
        ];
    }

    private function updateTotalRevenueTemplates(Connection $db, bool $rollback): void
    {
        [$from, $to] = $rollback
            ? [self::CHART_AFTER, self::CHART_BEFORE]
            : [self::CHART_BEFORE, self::CHART_AFTER];

        $templates = $db->table('templates')
            ->where('report', 'TOTAL_REVENUE_REFERENCE')
            ->lockForUpdate()
            ->get(['id', 'content_html', 'content_json']);

        foreach ($templates as $template) {
            $html = (string) ($template->content_html ?? '');
            $updatedHtml = str_replace($from, $to, $html);

            $rawJson = (string) ($template->content_json ?? '');
            $updatedJson = $rawJson;
            if ($rawJson !== '') {
                $decoded = json_decode($rawJson, true);
                if (is_array($decoded) && isset($decoded['detail']) && is_array($decoded['detail'])) {
                    foreach ($decoded['detail'] as &$block) {
                        if (is_array($block) && ($block['id'] ?? null) === 'total_revenue_chart' && is_string($block['content'] ?? null)) {
                            $block['content'] = str_replace($from, $to, $block['content']);
                        }
                    }
                    unset($block);
                    $updatedJson = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }
            }

            if ($updatedHtml !== $html || $updatedJson !== $rawJson) {
                $db->table('templates')->where('id', $template->id)->update([
                    'content_html' => $updatedHtml,
                    'content_json' => $updatedJson,
                ]);
            }
        }
    }
};
