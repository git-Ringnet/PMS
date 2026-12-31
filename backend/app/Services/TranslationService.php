<?php

namespace App\Services;

use App\Models\Language;
use App\Models\TranslationEntry;
use Illuminate\Support\Facades\DB;

/**
 * Từ điển đa ngôn ngữ dùng chung: chữ gốc tiếng Việt → bản dịch theo từng ngôn ngữ.
 * Dùng cho API giao diện và dịch nhãn cố định trên mẫu in / báo cáo.
 */
class TranslationService
{
    /** @var array<string, array{entries: array<string, string>, patterns: array<int, array>}> */
    private array $memo = [];

    /** @var array<string, array> */
    private array $rawDictionaries = [];

    public function enabled(): bool
    {
        return (bool) config('i18n.enabled', true);
    }

    public function sourceLanguage(): string
    {
        return (string) config('i18n.source_language', 'vi');
    }

    /** Chuẩn hóa chữ gốc: bỏ khoảng trắng đầu/cuối, gộp khoảng trắng liên tiếp. */
    public static function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    public static function hash(string $normalized): string
    {
        return sha1($normalized);
    }

    public static function isPattern(string $normalized): bool
    {
        return (bool) preg_match('/\{[a-zA-Z0-9_]+\}/', $normalized);
    }

    /** Tìm hoặc tạo dòng dịch theo chữ gốc. */
    public function findOrCreateEntry(string $source): ?TranslationEntry
    {
        $normalized = self::normalize($source);
        if ($normalized === '' || mb_strlen($normalized) > 1000) {
            return null;
        }

        return TranslationEntry::firstOrCreate(
            ['source_hash' => self::hash($normalized)],
            ['source' => $normalized, 'is_pattern' => self::isPattern($normalized)]
        );
    }

    /**
     * Phiên bản dữ liệu dịch, đổi mỗi khi có thêm / sửa / xóa bản dịch hoặc ngôn ngữ.
     * Tính trực tiếp trên DB hệ thống để mọi chi nhánh thấy cùng một phiên bản.
     */
    public function version(): string
    {
        $values = DB::connection($this->connection())->table('translation_values')
            ->selectRaw('COUNT(*) as c, MAX(updated_at) as m')->first();
        $languages = DB::connection($this->connection())->table('languages')
            ->selectRaw('COUNT(*) as c, MAX(updated_at) as m')->first();

        return substr(md5(json_encode([$values, $languages])), 0, 12);
    }

    /** @return array<int, array{code: string, name: string, flag: ?string, is_default: bool}> */
    public function activeLanguages(): array
    {
        return Language::where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get(['code', 'name', 'flag', 'is_default'])
            ->map(fn (Language $l) => [
                'code' => $l->code,
                'name' => $l->name,
                'flag' => $l->flag,
                'is_default' => $l->is_default,
            ])
            ->all();
    }

    /**
     * Từ điển cho một ngôn ngữ: [chữ gốc => bản dịch].
     * Với ngôn ngữ gốc (vi) chỉ trả các chữ khách sạn đã sửa lại.
     * 'scoped': bản dịch riêng theo màn hình / mẫu báo cáo (task 524), ưu tiên hơn bản dịch chung ở đúng nơi đó.
     *
     * @return array{entries: array<string, string>, patterns: array<string, string>, scoped: array<string, array{label: ?string, entries: array<string, string>, patterns: array<string, string>}>}
     */
    public function dictionary(string $lang): array
    {
        $rows = DB::connection($this->connection())->table('translation_values as v')
            ->join('translation_entries as e', 'e.id', '=', 'v.entry_id')
            ->where('v.lang_code', $lang)
            ->get(['e.source', 'e.is_pattern', 'v.scope', 'v.scope_label', 'v.value', 'v.default_value']);

        $isSource = $lang === $this->sourceLanguage();
        $entries = [];
        $patterns = [];
        $scoped = [];

        foreach ($rows as $row) {
            $scope = (string) ($row->scope ?? '');
            $text = $row->value;
            if (($text === null || $text === '') && ! $isSource && $scope === '') {
                $text = $row->default_value;
            }
            if ($text === null || $text === '') {
                continue;
            }
            if ($scope !== '') {
                // Bản dịch riêng trùng chữ gốc vẫn giữ: nghĩa là màn hình này muốn hiện đúng chữ gốc
                $bucket = $row->is_pattern ? 'patterns' : 'entries';
                $scoped[$scope] ??= ['label' => $row->scope_label, 'entries' => [], 'patterns' => []];
                if ($bucket === 'entries' || $this->patternHasLiteral($row->source)) {
                    $scoped[$scope][$bucket][$row->source] = $text;
                }
                continue;
            }
            if ($text === $row->source) {
                continue;
            }
            if ($row->is_pattern) {
                // Mẫu chỉ toàn {biến} sẽ khớp mọi đoạn chữ → bỏ qua
                if ($this->patternHasLiteral($row->source)) {
                    $patterns[$row->source] = $text;
                }
            } else {
                $entries[$row->source] = $text;
            }
        }

        return ['entries' => $entries, 'patterns' => $patterns, 'scoped' => $scoped];
    }

    private function patternHasLiteral(string $source): bool
    {
        return (bool) preg_match('/\p{L}/u', preg_replace('/\{[a-zA-Z0-9_]+\}/', '', $source) ?? '');
    }

    /** Dịch một đoạn chữ thuần (không chứa HTML). Trả về null nếu không có bản dịch. */
    public function translateText(string $text, string $lang, ?string $scope = null): ?string
    {
        $dict = $this->compiled($lang, $scope);
        if ($dict['entries'] === [] && $dict['patterns'] === []) {
            return null;
        }

        if (! preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $m)) {
            return null;
        }
        $core = self::normalize($m[2]);
        if ($core === '' || ! preg_match('/\p{L}/u', $core)) {
            return null;
        }

        if (isset($dict['entries'][$core])) {
            return $m[1] . $dict['entries'][$core] . $m[3];
        }

        // Nhãn kèm dấu ở cuối ("Ngày đến:", "Họ tên *") dùng chung bản dịch với nhãn không dấu
        if (preg_match('/^(.*?\p{L}.*?)(\s*[:：*]+)$/u', $core, $suffix) && isset($dict['entries'][$suffix[1]])) {
            return $m[1] . $dict['entries'][$suffix[1]] . $suffix[2] . $m[3];
        }

        foreach ($dict['patterns'] as $pattern) {
            if (preg_match($pattern['regex'], $core, $found) && $this->capturesFit($pattern, $found)) {
                $out = $pattern['value'];
                foreach ($pattern['names'] as $i => $name) {
                    // Giá trị biến cũng là chữ đã có bản dịch (vd tên trạng thái) thì dịch luôn
                    $value = $found[$i + 1];
                    $out = str_replace('{' . $name . '}', $dict['entries'][trim($value)] ?? $value, $out);
                }

                return $m[1] . $out . $m[3];
            }
        }

        return null;
    }

    /**
     * Dịch các nhãn cố định trong HTML mẫu in TRƯỚC khi thay dữ liệu {{...}},
     * nên dữ liệu thật (tên khách, số tiền...) không bao giờ bị dịch.
     * $mark(chữ gốc, chữ hiển thị): bọc lại từng nhãn (báo cáo dùng để biết nhãn nào đã dịch / cho bấm sửa).
     */
    public function translateTemplateHtml(string $html, ?string $lang, ?string $scope = null, ?callable $mark = null): string
    {
        if (! $this->enabled() || ! $lang || $html === '') {
            return $html;
        }
        $dict = $this->compiled($lang, $scope);
        if ($mark === null && $dict['entries'] === [] && $dict['patterns'] === []) {
            return $html;
        }

        // Không đụng vào nội dung <style>/<script>
        $parts = preg_split('/(<(?:style|script)\b[^>]*>.*?<\/(?:style|script)>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                continue;
            }
            $parts[$index] = preg_replace_callback('/>([^<>]+)</u', function (array $match) use ($lang, $scope, $mark): string {
                return '>' . $this->translateTextChunk($match[1], $lang, $scope, $mark) . '<';
            }, $part) ?? $part;
        }

        return implode('', $parts);
    }

    /** Dịch phần chữ nằm giữa các placeholder {{...}} của một đoạn text trong mẫu in. */
    private function translateTextChunk(string $chunk, string $lang, ?string $scope = null, ?callable $mark = null): string
    {
        $segments = preg_split('/(\{\{[^}]*\}\})/', $chunk, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($segments as $i => $segment) {
            if ($i % 2 === 1 || trim($segment) === '') {
                continue;
            }
            $decoded = html_entity_decode($segment, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $translated = $this->translateText($decoded, $lang, $scope);
            if ($translated !== null) {
                $segments[$i] = htmlspecialchars($translated, ENT_NOQUOTES, 'UTF-8');
            }
            if ($mark !== null && preg_match('/\p{L}/u', $decoded)) {
                $segments[$i] = $mark(self::normalize($decoded), $segments[$i]);
            }
        }

        return implode('', $segments);
    }

    /**
     * Dịch một giá trị trong dữ liệu báo cáo, chỉ khi là nhãn hệ thống có trong $labels (report-data-labels.json).
     * Chữ khác (tên khách, ghi chú...) trả về null.
     *
     * @param  array<string, true>  $labels
     * @return array{source: string, text: string, rest: string}|null
     */
    public function translateDataLabel(string $core, string $lang, ?string $scope, array $labels): ?array
    {
        $dict = $this->compiled($lang, $scope);
        if (isset($labels[$core])) {
            return ['source' => $core, 'text' => $dict['entries'][$core] ?? $core, 'rest' => ''];
        }
        // Nhãn kèm số: chú thích biểu đồ "Tiền Phòng: 45.20%", dòng nhóm "Đặt Cọc (3)" hoặc "Đặt Cọc (3" + "dòng)"
        if (preg_match('/^(.+?)(\s*[:(][\s\d.,()%]*)$/u', $core, $m) && isset($labels[$m[1]])) {
            return ['source' => $m[1], 'text' => $dict['entries'][$m[1]] ?? $m[1], 'rest' => $m[2]];
        }
        if (! str_contains($core, ':') && ! str_contains($core, ' - ')) {
            return null;
        }
        foreach ($this->dataPatterns($labels) as $source => $pattern) {
            if (! preg_match($pattern['regex'], $core, $found)) {
                continue;
            }
            $values = [];
            foreach ($pattern['names'] as $i => $name) {
                $value = $found[$i + 1];
                $inner = str_contains($value, ' - ') ? null : $this->translateDataLabel($value, $lang, $scope, $labels);
                $values['{' . $name . '}'] = $inner === null ? $value : $inner['text'] . $inner['rest'];
            }

            return ['source' => $source, 'text' => strtr($dict['pattern_values'][$source] ?? $source, $values), 'rest' => ''];
        }

        return null;
    }

    /** @var array<string, array{regex: string, names: array<int, string>}>|null */
    private ?array $dataPatterns = null;

    /** Mẫu câu có {biến} trong danh sách nhãn dữ liệu, mẫu nhiều chữ cố định hơn được thử trước. */
    private function dataPatterns(array $labels): array
    {
        if ($this->dataPatterns === null) {
            $sources = array_filter(array_map('strval', array_keys($labels)), [self::class, 'isPattern']);
            $length = fn (string $source): int => mb_strlen(preg_replace('/\{[a-zA-Z0-9_]+\}/', '', $source));
            usort($sources, fn (string $a, string $b): int => $length($b) <=> $length($a));
            $this->dataPatterns = [];
            foreach ($sources as $source) {
                preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $source, $names);
                $this->dataPatterns[$source] = [
                    'regex' => '/^' . preg_replace('/\\\\\{[a-zA-Z0-9_]+\\\\\}/', '(.*?)', preg_quote($source, '/')) . '$/u',
                    'names' => $names[1],
                ];
            }
        }

        return $this->dataPatterns;
    }

    /** @return array{labels: array<int, string>, gender_labels: array<int, string>, short_labels: array<string, array<string, string>>} */
    public static function reportDataLabels(): array
    {
        static $data = null;

        return $data ??= (json_decode((string) @file_get_contents(database_path('data/i18n/report-data-labels.json')), true) ?: [])
            + ['labels' => [], 'gender_labels' => [], 'short_labels' => []];
    }

    /** Từ điển đã biên dịch (mẫu câu → regex), nhớ trong suốt request. Có scope thì bản dịch riêng đè lên bản chung. */
    private function compiled(string $lang, ?string $scope = null): array
    {
        $scope = (string) $scope;
        $key = $lang . '|' . $scope;
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        try {
            $dict = $this->rawDictionaries[$lang] ??= $this->dictionary($lang);
        } catch (\Throwable $e) {
            $dict = ['entries' => [], 'patterns' => [], 'scoped' => []];
        }
        if ($scope !== '' && isset($dict['scoped'][$scope])) {
            $dict = [
                // Dùng + (không dùng array_merge) để khóa dạng số như "101" không bị đánh lại chỉ số; vế trái (bản riêng) thắng
                'entries' => $dict['scoped'][$scope]['entries'] + $dict['entries'],
                'patterns' => $dict['scoped'][$scope]['patterns'] + $dict['patterns'],
            ];
        }

        $patterns = [];
        foreach ($dict['patterns'] as $source => $value) {
            preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $source, $names);
            $regex = preg_quote($source, '/');
            $regex = preg_replace('/\\\\\{[a-zA-Z0-9_]+\\\\\}/', '(.*?)', $regex);
            // Mẫu có ít chữ cố định (vd "{0} ngày") rất dễ khớp nhầm cả câu dài → giới hạn giá trị biến tối đa 3 từ
            $literal = trim(preg_replace('/\{[a-zA-Z0-9_]+\}/', ' ', $source) ?? '');
            $literalWords = $literal === '' ? 0 : count(preg_split('/\s+/u', $literal));
            $patterns[] = [
                'literal_length' => mb_strlen(str_replace(' ', '', $literal)),
                'regex' => '/^' . $regex . '$/u',
                'names' => $names[1],
                'value' => $value,
                'max_capture_words' => $literalWords < 3 ? 3 : PHP_INT_MAX,
            ];
        }

        // Mẫu cụ thể hơn (nhiều chữ cố định hơn) được thử trước
        usort($patterns, fn (array $a, array $b) => $b['literal_length'] <=> $a['literal_length']);

        return $this->memo[$key] = ['entries' => $dict['entries'], 'patterns' => $patterns, 'pattern_values' => $dict['patterns']];
    }

    private function capturesFit(array $pattern, array $found): bool
    {
        foreach (array_slice($found, 1) as $part) {
            if (count(preg_split('/\s+/u', trim($part))) > $pattern['max_capture_words']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Địa chỉ Việt Nam viết theo kiểu tiếng Anh: "195 Nguyễn Thiện Thuật, Phường Nha Trang, Tỉnh Khánh Hòa"
     * → "195 Nguyen Thien Thuat, Nha Trang Ward, Khanh Hoa Province". Chỉ dùng khi chưa có bản dịch nhập tay.
     */
    public static function englishAddress(string $address): string
    {
        $units = [
            'phường|p\.' => 'Ward', 'xã' => 'Commune', 'thị trấn' => 'Town', 'thị xã' => 'Town',
            'quận|q\.' => 'District', 'huyện|h\.' => 'District', 'thành phố|tp\.?' => 'City', 'tỉnh|t\.' => 'Province',
            'đường' => 'Street', 'khu phố' => 'Quarter',
        ];
        $parts = array_map(function (string $part) use ($units): string {
            $part = preg_replace('/^số\s+(?=\d)/iu', '', trim($part));
            if (preg_match('/^việt\s*nam\.?$/iu', $part)) {
                return 'Vietnam';
            }
            foreach ($units as $prefix => $unit) {
                // "12 đường Trần Phú" → "12 Trần Phú Street"; "Quận 1" → "District 1"
                if (preg_match('/^(\d\S*\s+)?(?:'.$prefix.')\s*(?<=[\s.])(.+)$/iu', $part, $m)) {
                    return $m[1].(preg_match('/^\d+$/', $m[2]) ? $unit.' '.$m[2] : $m[2].' '.$unit);
                }
            }

            return $part;
        }, explode(',', $address));

        return \Illuminate\Support\Str::ascii(implode(', ', $parts), 'vi');
    }

    public function forget(): void
    {
        $this->memo = [];
        $this->rawDictionaries = [];
    }

    /** Phạm vi bản dịch riêng của một mẫu in / báo cáo. */
    public static function templateScope(?string $templateName): ?string
    {
        $name = self::normalize((string) $templateName);

        return $name === '' ? null : mb_substr('template:' . $name, 0, 191);
    }

    private function connection(): string
    {
        return config('database_domains.system_connection', 'mysql_system');
    }
}
