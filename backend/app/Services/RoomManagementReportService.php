<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Màn hình Quản lý phòng (chuyển từ sp_065 / sp_232 / sp_223 của hệ thống cũ).
 *  - statistics(): thống kê phòng theo từng ngày + cột Tổng cộng (sp_065).
 *  - revenue():    doanh thu bộ phận theo từng ngày + Total / MTD / YTD / cột so sánh (sp_232 + sp_223).
 */
class RoomManagementReportService
{
    public const MAX_DAYS = 62;

    private const DEFAULT_REVENUE_CODES = 'RM,EB,KC';

    /** Mã dịch vụ đã có dòng riêng; mã còn lại rơi vào Miscell (sp_232 @Mis). */
    private const KNOWN_SERVICE_CODES = ['RM', 'EB', 'ER', 'UP', 'EP', 'XM', 'PU', 'TO', 'EI', 'LO', 'CN', 'PH', 'MB', 'LA', 'BR', 'BK', 'SP', 'FB', 'RB', 'CB', 'PC', 'BU', 'AL', 'BD', 'BF', 'MC', 'BH', 'IS', 'TT', 'FU', 'HA', 'TG', 'SM', 'CM', 'SB', 'TE', 'BE', 'DO', 'TK', 'XT', 'RF', 'NB', 'RD', 'V1', 'V2', 'V3', 'VA', 'XK', 'DN', 'HN', 'LH', 'MR', 'WS'];

    /* ------------------------------------------------------------------ */
    /* Thống kê phòng (sp_065)                                              */
    /* ------------------------------------------------------------------ */

    public function statistics(string $from, string $to): array
    {
        [$fromC, $toC] = $this->range($from, $to);
        $systemDate = app(RoomAvailabilityService::class)->getSystemDate()->copy()->startOfDay();
        $opDate = $this->operationDate();
        if ($opDate && $fromC->lt($opDate)) {
            $fromC = $opDate->copy();
            if ($toC->lt($fromC)) {
                $toC = $fromC->copy();
            }
        }

        $days = $this->dayList($fromC, $toC);
        $blank = fn () => array_merge(
            array_fill_keys(array_keys(self::statMetricKeys()), 0.0),
            [
                'inhouse_adult' => 0, 'inhouse_child' => 0,
                'arrival_adult' => 0, 'arrival_child' => 0,
                'departure_adult' => 0, 'departure_child' => 0,
            ]
        );
        $perDay = [];
        foreach ($days as $d) {
            $perDay[$d] = $blank();
        }

        $eligible = (int) DB::table('rooms')->where('is_internal', 0)->where('room_number', 'not like', '0%')->count();
        foreach ($days as $d) {
            $perDay[$d]['total_room'] = $eligible;
        }

        $this->fillLocks($perDay, $fromC, $toC);
        $this->fillOccupancy($perDay, $fromC, $toC, $systemDate);
        $this->fillMovements($perDay, $fromC, $toC);
        $this->fillCounters($perDay, $fromC, $toC);

        // Tổng cộng: cộng các số đếm, các chỉ số % / giá bình quân tính lại từ tổng.
        $total = $blank();
        foreach ($days as $d) {
            foreach (self::statMetricKeys() as $key => $meta) {
                if ($meta['sum'] && $meta['format'] !== 'pair') {
                    $total[$key] += $perDay[$d][$key];
                }
            }
            foreach (['inhouse_adult', 'inhouse_child', 'arrival_adult', 'arrival_child', 'departure_adult', 'departure_child'] as $pk) {
                $total[$pk] += $perDay[$d][$pk];
            }
        }
        foreach ($days as $d) {
            $this->deriveStats($perDay[$d]);
        }
        $this->deriveStats($total);

        $rows = [];
        foreach (self::statMetricKeys() as $key => $meta) {
            $values = [];
            foreach ($days as $d) {
                $values[$d] = $perDay[$d][$key];
            }
            $rows[] = [
                'key' => $key,
                'label' => $meta['label'],
                'format' => $meta['format'],
                'style' => $meta['style'],
                'values' => $values,
                'total' => $total[$key],
            ];
        }

        return [
            'mode' => 'statistics',
            'from' => $fromC->toDateString(),
            'to' => $toC->toDateString(),
            'system_date' => $systemDate->toDateString(),
            'days' => $days,
            'rows' => $rows,
        ];
    }

    private static function statMetricKeys(): array
    {
        // sum=true: cột Tổng cộng cộng dồn các ngày; sum=false: tính lại từ tổng (derive).
        return [
            'total_room' => ['label' => 'Tổng Phòng', 'format' => 'int', 'style' => 'bold', 'sum' => true],
            'ooo' => ['label' => 'Phòng Khóa Hư Hỏng', 'format' => 'int', 'style' => '', 'sum' => true],
            'oos' => ['label' => 'Phòng Khóa Dịch Vụ', 'format' => 'int', 'style' => '', 'sum' => true],
            'available' => ['label' => 'Tổng Phòng Có Thể Bán', 'format' => 'int', 'style' => 'bold', 'sum' => false],
            'definite' => ['label' => 'Đặt Phòng Đảm Bảo', 'format' => 'int', 'style' => '', 'sum' => true],
            'tentative' => ['label' => 'Đặt Phòng Chưa Đảm Bảo', 'format' => 'int', 'style' => '', 'sum' => true],
            'series' => ['label' => 'Đăng ký series', 'format' => 'int', 'style' => '', 'sum' => true],
            'allotment' => ['label' => 'Allotment', 'format' => 'int', 'style' => '', 'sum' => true],
            'occupied' => ['label' => 'Phòng Ở', 'format' => 'int', 'style' => 'red', 'sum' => true],
            'occupied_wo_hu' => ['label' => 'Phòng Ở (Không Gồm Nội Bộ)', 'format' => 'int', 'style' => '', 'sum' => false],
            'occupied_wo_hu_comp' => ['label' => 'Phòng Ở (Không Gồm Nội Bộ, MP)', 'format' => 'int', 'style' => '', 'sum' => false],
            'comp' => ['label' => 'Phòng Miễn Phí', 'format' => 'int', 'style' => 'bold', 'sum' => true],
            'hu' => ['label' => 'Phòng Nội Bộ', 'format' => 'int', 'style' => 'bold', 'sum' => true],
            'occ_pct' => ['label' => 'Công Suất Phòng', 'format' => 'pct', 'style' => '', 'sum' => false],
            'occ_pct_wo_hu' => ['label' => 'Công Suất (Không Gồm Nội Bộ)', 'format' => 'pct', 'style' => '', 'sum' => false],
            'arr_wo_hu' => ['label' => 'Giá Phòng Trung Bình (Không Gồm Nội Bộ)', 'format' => 'money', 'style' => '', 'sum' => false],
            'arr_wo_hu_comp' => ['label' => 'Giá Phòng Trung Bình (Không Gồm Nội Bộ,MP)', 'format' => 'money', 'style' => '', 'sum' => false],
            'inhouse_guest' => ['label' => 'Khách Ở (Ng.lớn/T.em)', 'format' => 'pair', 'style' => '', 'sum' => true],
            'arrival_room' => ['label' => 'Phòng Đến', 'format' => 'int', 'style' => 'red', 'sum' => true],
            'arrival_guest' => ['label' => 'Khách Đến (Ng.lớn/T.em)', 'format' => 'pair', 'style' => '', 'sum' => true],
            'departure_room' => ['label' => 'Phòng Đi', 'format' => 'int', 'style' => 'red', 'sum' => true],
            'departure_guest' => ['label' => 'Khách Đi (Ng.lớn/T.em)', 'format' => 'pair', 'style' => '', 'sum' => true],
            'room_revenue' => ['label' => 'Doanh Thu Tiền Phòng (Gồm Ăn Sáng)', 'format' => 'money', 'style' => 'bold', 'sum' => true],
            'extra_bed' => ['label' => 'Thêm Giường', 'format' => 'int', 'style' => '', 'sum' => true],
            'back_to_back' => ['label' => 'Phòng Khách Đi-Đến Liên Tục', 'format' => 'int', 'style' => '', 'sum' => true],
            'day_use' => ['label' => 'Phòng Nghỉ Giờ', 'format' => 'int', 'style' => '', 'sum' => true],
            'early_departure' => ['label' => 'Phòng Trả Sớm', 'format' => 'int', 'style' => '', 'sum' => true],
            'no_show' => ['label' => 'Phòng Khách Không Đến', 'format' => 'int', 'style' => '', 'sum' => true],
            'cancel' => ['label' => 'Phòng Hủy', 'format' => 'int', 'style' => '', 'sum' => true],
            'walk_in' => ['label' => 'Khách Đến Không Đặt Phòng Trước', 'format' => 'int', 'style' => '', 'sum' => true],
            'vacant' => ['label' => 'Phòng Trống', 'format' => 'int', 'style' => '', 'sum' => false],
        ];
    }

    private function deriveStats(array &$m): void
    {
        $m['available'] = $m['total_room'] - $m['ooo'];
        $m['occupied_wo_hu'] = $m['occupied'] - $m['hu'];
        $m['occupied_wo_hu_comp'] = $m['occupied'] - $m['hu'] - $m['comp'];
        $avail = $m['available'] > 0 ? $m['available'] : 1;
        $m['occ_pct'] = round($m['occupied'] / $avail * 100, 2);
        $m['occ_pct_wo_hu'] = round(($m['occupied'] - $m['hu']) / $avail * 100, 2);
        $m['arr_wo_hu'] = round($m['room_revenue'] / ($m['occupied_wo_hu'] != 0 ? $m['occupied_wo_hu'] : 1), 0);
        $m['arr_wo_hu_comp'] = round($m['room_revenue'] / ($m['occupied_wo_hu_comp'] != 0 ? $m['occupied_wo_hu_comp'] : 1), 0);
        $m['vacant'] = $m['available'] - $m['occupied'];
        $m['inhouse_guest'] = ((int) ($m['inhouse_adult'] ?? 0)).'/'.((int) ($m['inhouse_child'] ?? 0));
        $m['arrival_guest'] = ((int) ($m['arrival_adult'] ?? 0)).'/'.((int) ($m['arrival_child'] ?? 0));
        $m['departure_guest'] = ((int) ($m['departure_adult'] ?? 0)).'/'.((int) ($m['departure_child'] ?? 0));
    }

    /** Phòng khóa OOO / OOS theo ngày (mỗi phòng tính 1 lần mỗi ngày). */
    private function fillLocks(array &$perDay, Carbon $from, Carbon $to): void
    {
        $locks = DB::table('room_locks as rl')
            ->join('rooms as r', 'r.room_number', '=', 'rl.room_number')
            ->whereRaw('COALESCE(rl.is_active, 1) = 1')
            ->whereRaw("COALESCE(rl.status, '1') <> '2'")
            ->where('r.is_internal', 0)
            ->where('rl.room_number', 'not like', '0%')
            ->whereDate('rl.end_date', '>=', $from->toDateString())
            ->whereDate('rl.start_date', '<=', $to->toDateString())
            ->get(['rl.room_number', 'rl.lock_type', 'rl.start_date', 'rl.end_date']);

        $seen = [];
        foreach ($locks as $lock) {
            $type = strtoupper((string) $lock->lock_type);
            if (! in_array($type, ['OOO', 'OOS'], true)) {
                continue;
            }
            $s = Carbon::parse($lock->start_date)->startOfDay()->max($from);
            $e = Carbon::parse($lock->end_date)->startOfDay()->min($to);
            for ($c = $s->copy(); $c->lte($e); $c->addDay()) {
                $d = $c->toDateString();
                $k = $type.'|'.$lock->room_number.'|'.$d;
                if (isset($seen[$k])) {
                    continue;
                }
                $seen[$k] = true;
                $perDay[$d][$type === 'OOO' ? 'ooo' : 'oos']++;
            }
        }
    }

    /**
     * Phòng ở / nội bộ / miễn phí / khách ở / doanh thu tiền phòng / phân loại đặt phòng / walk-in.
     * Ngày đã qua lấy từ bill tiền phòng đã post; từ ngày hệ thống trở đi lấy theo booking (giống Dự đoán bán phòng).
     */
    private function fillOccupancy(array &$perDay, Carbon $from, Carbon $to, Carbon $systemDate): void
    {
        $lastPosted = $systemDate->copy()->subDay();

        if ($from->lte($lastPosted)) {
            $postedTo = $to->min($lastPosted)->toDateString();
            $rows = DB::select(<<<'SQL'
SELECT DATE(COALESCE(rnb.date, sb.Date)) AS dt,
       br.id AS br_id,
       MAX(CASE WHEN UPPER(COALESCE(NULLIF(TRIM(rnb.rate_code), ''), br.rate_code, '')) = 'HU' THEN 1 ELSE 0 END) AS is_hu,
       MAX(CASE WHEN UPPER(COALESCE(NULLIF(TRIM(rnb.rate_code), ''), br.rate_code, '')) = 'FOC'
                  OR (UPPER(COALESCE(NULLIF(TRIM(rnb.rate_code), ''), br.rate_code, '')) <> 'HU' AND COALESCE(sb.Amount, 0) = 0)
                THEN 1 ELSE 0 END) AS is_comp,
       COALESCE(MAX(rnb.adult), MAX(br.adults), 0) AS adults,
       COALESCE(MAX(rnb.child), MAX(br.children_qty), 0) + COALESCE(MAX(br.babies), 0) AS children,
       MAX(rs.bk_definite) AS bk_definite,
       MAX(CASE WHEN UPPER(COALESCE(cs.code, '')) = 'WALKIN' THEN 1 ELSE 0 END) AS walk_in
FROM service_bills sb
INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), '')) AND br.deleted_at IS NULL
INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status <> 4
LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
LEFT JOIN rooms r ON r.room_number = br.room_number
WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3 AND sb.ServiceId = 'RM'
  AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN ? AND ?
  AND COALESCE(rs.is_availability, 1) = 1
  AND COALESCE(r.is_internal, 0) = 0
  AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
GROUP BY DATE(COALESCE(rnb.date, sb.Date)), br.id
SQL, [$from->toDateString(), $postedTo]);

            foreach ($rows as $row) {
                $this->addOccupancy($perDay[$row->dt], (int) $row->is_hu, (int) $row->is_comp, (int) $row->adults, (int) $row->children, $row->bk_definite, (int) $row->walk_in);
            }

            // Doanh thu tiền phòng ngày đã qua (gồm ăn sáng): bill theo mã cấu hình Revenue + ăn sáng tách gói trên bill phòng.
            $codes = $this->revenueCodes();
            $in = implode(',', array_fill(0, count($codes), '?'));
            $rev = DB::select(
                "SELECT DATE(sb.Date) AS dt, SUM(COALESCE(sbd.Amount, 0)) AS amt
                 FROM service_bills sb
                 INNER JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
                   AND COALESCE(sbd.Pack1, '') NOT IN ('MR', 'WD')
                   AND (UPPER(sbd.ServiceId) IN ($in) OR (UPPER(sbd.ServiceId) = 'BF' AND sb.ServiceId = 'RM'))
                   AND DATE(sb.Date) BETWEEN ? AND ?
                 GROUP BY DATE(sb.Date)",
                array_merge($codes, [$from->toDateString(), $postedTo])
            );
            foreach ($rev as $row) {
                $perDay[$row->dt]['room_revenue'] += (float) $row->amt;
            }
        }

        $futureFrom = $from->max($systemDate);
        if ($futureFrom->lte($to)) {
            $rows = DB::select(<<<'SQL'
SELECT DATE(br.arrival_date) AS arr, DATE(br.departure_date) AS dep, COALESCE(br.is_day_use, 0) AS is_day_use,
       UPPER(COALESCE(br.rate_code, '')) AS rate_code, COALESCE(br.rate, 0) AS rate, COALESCE(br.adults, 0) AS adults,
       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS children,
       rs.bk_definite AS bk_definite, CASE WHEN UPPER(COALESCE(cs.code, '')) = 'WALKIN' THEN 1 ELSE 0 END AS walk_in
FROM booking_rooms br
INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
LEFT JOIN rooms r ON r.room_number = br.room_number
WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
  AND DATE(br.departure_date) >= ? AND DATE(br.arrival_date) <= ?
  AND COALESCE(rs.is_availability, 1) = 1
  AND COALESCE(r.is_internal, 0) = 0
  AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
SQL, [$futureFrom->toDateString(), $to->toDateString()]);

            foreach ($rows as $row) {
                $isHu = $row->rate_code === 'HU' ? 1 : 0;
                $isComp = ($row->rate_code === 'FOC' || ($row->rate_code !== 'HU' && (float) $row->rate == 0.0)) ? 1 : 0;
                $arr = Carbon::parse($row->arr);
                $dep = Carbon::parse($row->dep);
                $sameDay = $arr->eq($dep);
                for ($c = $futureFrom->copy(); $c->lte($to); $c->addDay()) {
                    $inStay = $c->gte($arr) && $c->lt($dep);
                    $dayUse = $sameDay && (int) $row->is_day_use === 1 && $c->eq($arr);
                    if (! $inStay && ! $dayUse) {
                        continue;
                    }
                    $d = $c->toDateString();
                    $this->addOccupancy($perDay[$d], $isHu, $isComp, (int) $row->adults, (int) $row->children, $row->bk_definite, (int) $row->walk_in);
                    $perDay[$d]['room_revenue'] += (float) $row->rate;
                }
            }
        }
    }

    private function addOccupancy(array &$day, int $isHu, int $isComp, int $adults, int $children, $bkDefinite, int $walkIn): void
    {
        $day['occupied']++;
        $day['hu'] += $isHu;
        $day['comp'] += $isComp;
        $day['inhouse_adult'] += $adults;
        $day['inhouse_child'] += $children;
        $day['walk_in'] += $walkIn;
        if ($bkDefinite === null || (int) $bkDefinite === 1) {
            $day['definite']++;
        } elseif ((int) $bkDefinite === 0) {
            $day['tentative']++;
        } elseif ((int) $bkDefinite === 2) {
            $day['series']++;
        } else {
            $day['allotment']++;
        }
    }

    /** Phòng/khách đến, đi; phòng đi-đến liên tục; nghỉ giờ; trả sớm. */
    private function fillMovements(array &$perDay, Carbon $from, Carbon $to): void
    {
        $f = $from->toDateString();
        $t = $to->toDateString();
        $movement = "FROM booking_rooms br
                 INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
                 LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
                 WHERE br.deleted_at IS NULL
                   AND COALESCE(rs.is_availability, 1) = 1
                   AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')";

        // Count the first room of a stay, including a stay moved later that day.
        $base = $movement.' AND br.status IN (0, 1, 2)';
        $arrivals = $movement.' AND br.status IN (0, 1, 2, 100)'
            ." AND NOT EXISTS (
                       SELECT 1 FROM booking_rooms prior_room
                       WHERE prior_room.booking_id = br.booking_id AND prior_room.status = 100
                         AND prior_room.deleted_at IS NULL AND prior_room.move_room = br.id
                   )";

        foreach (DB::select("SELECT DATE(br.arrival_date) AS dt, COUNT(*) AS rooms, COALESCE(SUM(br.adults), 0) AS adults, COALESCE(SUM(COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)), 0) AS children, SUM(CASE WHEN COALESCE(br.is_day_use, 0) = 1 THEN 1 ELSE 0 END) AS day_use $arrivals AND DATE(br.arrival_date) BETWEEN ? AND ? GROUP BY DATE(br.arrival_date)", [$f, $t]) as $r) {
            $perDay[$r->dt]['arrival_room'] += (int) $r->rooms;
            $perDay[$r->dt]['arrival_adult'] += (int) $r->adults;
            $perDay[$r->dt]['arrival_child'] += (int) $r->children;
            $perDay[$r->dt]['day_use'] += (int) $r->day_use;
        }

        foreach (DB::select("SELECT DATE(COALESCE(br.CheckoutDate, br.departure_date)) AS dt, COUNT(*) AS rooms, COALESCE(SUM(br.adults), 0) AS adults, COALESCE(SUM(COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)), 0) AS children $base AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN ? AND ? GROUP BY DATE(COALESCE(br.CheckoutDate, br.departure_date))", [$f, $t]) as $r) {
            $perDay[$r->dt]['departure_room'] += (int) $r->rooms;
            $perDay[$r->dt]['departure_adult'] += (int) $r->adults;
            $perDay[$r->dt]['departure_child'] += (int) $r->children;
        }

        // Đi-đến liên tục: cùng một phòng vừa có khách đi vừa có khách đến trong ngày.
        foreach (DB::select("SELECT x.dt, COUNT(DISTINCT x.room_number) AS rooms FROM (
                    SELECT DATE(br.arrival_date) AS dt, br.room_number $arrivals AND br.room_number IS NOT NULL AND DATE(br.arrival_date) BETWEEN ? AND ?
                 ) x INNER JOIN (
                    SELECT DATE(COALESCE(br.CheckoutDate, br.departure_date)) AS dt, br.room_number $base AND br.room_number IS NOT NULL AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN ? AND ?
                 ) y ON y.dt = x.dt AND y.room_number = x.room_number GROUP BY x.dt", [$f, $t, $f, $t]) as $r) {
            $perDay[$r->dt]['back_to_back'] += (int) $r->rooms;
        }

        // Trả sớm: trả phòng khi số đêm ở thực tế ít hơn số đêm đặt.
        foreach (DB::select("SELECT DATE(br.CheckoutDate) AS dt, COUNT(DISTINCT br.id) AS rooms $base
                   AND br.ActutalNumOfDays IS NOT NULL AND br.ActutalNumOfDays <> -1 AND br.ActutalNumOfDays < br.NumOfDays
                   AND DATE(br.CheckoutDate) BETWEEN ? AND ? GROUP BY DATE(br.CheckoutDate)", [$f, $t]) as $r) {
            $perDay[$r->dt]['early_departure'] += (int) $r->rooms;
        }
    }

    /** Thêm giường, không đến, hủy phòng. */
    private function fillCounters(array &$perDay, Carbon $from, Carbon $to): void
    {
        $f = $from->toDateString();
        $t = $to->toDateString();

        foreach (DB::select("SELECT DATE(sb.Date) AS dt, COUNT(*) AS n FROM service_bills sb
                INNER JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
                WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3 AND UPPER(sbd.ServiceId) = 'EB'
                  AND DATE(sb.Date) BETWEEN ? AND ? GROUP BY DATE(sb.Date)", [$f, $t]) as $r) {
            $perDay[$r->dt]['extra_bed'] += (int) $r->n;
        }

        foreach (DB::select("SELECT DATE(nl.noshow_date) AS dt, COUNT(DISTINCT nl.booking_room_id) AS n FROM noshow_logs nl
                INNER JOIN booking_rooms br ON br.id = nl.booking_room_id
                WHERE DATE(nl.noshow_date) BETWEEN ? AND ? GROUP BY DATE(nl.noshow_date)", [$f, $t]) as $r) {
            $perDay[$r->dt]['no_show'] += (int) $r->n;
        }

        foreach (DB::select("SELECT DATE(cancelled_at) AS dt, COUNT(*) AS n FROM booking_cancel_logs
                WHERE booking_room_id IS NOT NULL AND DATE(cancelled_at) BETWEEN ? AND ? GROUP BY DATE(cancelled_at)", [$f, $t]) as $r) {
            $perDay[$r->dt]['cancel'] += (int) $r->n;
        }
    }

    /* ------------------------------------------------------------------ */
    /* Doanh thu (sp_232 + sp_223)                                          */
    /* ------------------------------------------------------------------ */

    public function revenue(string $from, string $to, bool $notTax = false, ?string $cmpFrom = null, ?string $cmpTo = null): array
    {
        [$fromC, $toC] = $this->range($from, $to);
        $monthStart = $toC->copy()->startOfMonth();
        $yearStart = $toC->copy()->startOfYear();

        $cmp = null;
        if ($cmpFrom && $cmpTo) {
            [$cmpFromC, $cmpToC] = $this->range($cmpFrom, $cmpTo, false);
            $cmp = [$cmpFromC, $cmpToC];
        }

        $scanFrom = $fromC->copy()->min($yearStart);
        $scanTo = $toC->copy();
        if ($cmp) {
            $scanFrom = $scanFrom->min($cmp[0]);
            $scanTo = $scanTo->max($cmp[1]);
        }

        $amountCol = $notTax ? 'COALESCE(sbd.OriginalRate, 0)' : 'COALESCE(sbd.Amount, 0)';
        $raw = DB::select(<<<SQL
SELECT DATE(sb.Date) AS dt, UPPER(sbd.ServiceId) AS svc, COALESCE(sbd.DepartmentId, '') AS dept,
       COALESCE(sb.ServiceId, '') AS bill_svc, COALESCE(sb.Outlet, '') AS outlet,
       CASE WHEN COALESCE(br.is_day_use, 0) = 1 AND (br.actual_arrival_date IS NULL OR DATE(br.actual_arrival_date) = DATE(br.arrival_date)) THEN 1 ELSE 0 END AS day_use,
       CASE WHEN fb.code IS NOT NULL THEN 1 ELSE 0 END AS fb_outlet,
       CASE WHEN sb.PaymentId IS NOT NULL AND TRIM(CAST(sb.PaymentId AS CHAR)) <> '' THEN 1 ELSE 0 END AS is_paid,
       SUM($amountCol) AS amt, SUM(COALESCE(sbd.ServiceChargeAmount, 0)) AS sc,
       SUM(COALESCE(sbd.SpecialTaxAmount, 0)) AS st, SUM(COALESCE(sbd.TaxAmount, 0)) AS vat
FROM service_bills sb
INNER JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
LEFT JOIN (SELECT DISTINCT code FROM outlets WHERE department_code = 'FB' AND code IS NOT NULL AND code <> '') fb ON fb.code = sb.Outlet
LEFT JOIN booking_rooms br ON br.id = NULLIF(TRIM(sb.RentalRoomId1), '')
WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
  AND COALESCE(sbd.Pack1, '') NOT IN ('MR', 'WD')
  AND DATE(sb.Date) BETWEEN ? AND ?
  AND (sb.PaymentId IS NULL OR NOT EXISTS (
        SELECT 1 FROM payments p
        INNER JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
        WHERE (p.payment_id = sb.PaymentId OR (p.legacy_id IS NOT NULL AND p.legacy_id = sb.PaymentId))
          AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) NOT IN (3, 4) AND COALESCE(pm.is_free, 0) = 1))
GROUP BY dt, svc, dept, bill_svc, outlet, day_use, fb_outlet, is_paid
SQL, [$scanFrom->toDateString(), $scanTo->toDateString()]);

        // item => date => value  (mọi chỉ tiêu cộng dồn được)
        $items = self::revenueItems();
        $byDate = [];
        foreach ($raw as $r) {
            $code = $this->classify($r);
            foreach ([$code, 'TOTAL'] as $k) {
                $byDate[$k][$r->dt] = ($byDate[$k][$r->dt] ?? 0) + (float) $r->amt;
            }
            $byDate['SC'][$r->dt] = ($byDate['SC'][$r->dt] ?? 0) + (float) $r->sc;
            $byDate['ST'][$r->dt] = ($byDate['ST'][$r->dt] ?? 0) + (float) $r->st;
            $byDate['VAT'][$r->dt] = ($byDate['VAT'][$r->dt] ?? 0) + (float) $r->vat;
            $paidKey = (int) $r->is_paid === 1 ? 'PAID' : 'UNPAID';
            $byDate[$paidKey][$r->dt] = ($byDate[$paidKey][$r->dt] ?? 0) + (float) $r->amt;
        }

        // Dòng tổng nhóm = cộng các dòng con.
        foreach (['FO', 'HK', 'FB', 'MC'] as $grp) {
            foreach ($items as $it) {
                if (($it['group'] ?? null) === $grp && ! empty($it['code'])) {
                    foreach ($byDate[$it['code']] ?? [] as $d => $v) {
                        $byDate[$grp.'-SUM'][$d] = ($byDate[$grp.'-SUM'][$d] ?? 0) + $v;
                    }
                }
            }
        }

        $sum = function (string $code, Carbon $a, Carbon $b) use ($byDate): float {
            $as = $a->toDateString();
            $bs = $b->toDateString();
            $total = 0.0;
            foreach ($byDate[$code] ?? [] as $d => $v) {
                if ($d >= $as && $d <= $bs) {
                    $total += $v;
                }
            }

            return $total;
        };

        $days = $this->dayList($fromC, $toC);
        $rows = [];
        foreach ($items as $it) {
            $code = $it['code'];
            $values = [];
            foreach ($days as $d) {
                $values[$d] = (float) ($byDate[$code][$d] ?? 0);
            }
            $row = [
                'key' => $code,
                'label' => $it['label'],
                'style' => $it['style'],
                'values' => $values,
                'total' => $sum($code, $fromC, $toC),
                'mtd' => $sum($code, $monthStart, $toC),
                'ytd' => $sum($code, $yearStart, $toC),
            ];
            if ($cmp) {
                $row['compare'] = $sum($code, $cmp[0], $cmp[1]);
            }
            $rows[] = $row;
        }

        return [
            'mode' => 'revenue',
            'from' => $fromC->toDateString(),
            'to' => $toC->toDateString(),
            'mtd_from' => $monthStart->toDateString(),
            'ytd_from' => $yearStart->toDateString(),
            'not_tax' => $notTax,
            'compare' => $cmp ? ['from' => $cmp[0]->toDateString(), 'to' => $cmp[1]->toDateString()] : null,
            'days' => $days,
            'rows' => $rows,
        ];
    }

    private function classify(object $r): string
    {
        $svc = $r->svc;
        $dayUse = (int) $r->day_use === 1;
        $fb = (int) $r->fb_outlet === 1;

        if (in_array($svc, ['RM', 'CN'], true) && ! ($svc === 'RM' && $dayUse)) {
            return 'FO-01';
        }
        if ($svc === 'RM' && $dayUse) {
            return 'FO-02';
        }
        $map = [
            'EB' => 'FO-03', 'SB' => 'FO-05', 'EI' => 'FO-06', 'LO' => 'FO-07', 'UP' => 'FO-08', 'RD' => 'FO-10',
            'VA' => 'FO-12', 'NB' => 'FO-13', 'MB' => 'HK-01', 'LA' => 'HK-02', 'SM' => 'FB-05',
        ];
        if (isset($map[$svc])) {
            return $map[$svc];
        }
        if (in_array($svc, ['ER', 'EP', 'TE'], true)) {
            return 'FO-04';
        }
        if (in_array($svc, ['TO', 'XM', 'CM', 'XR', 'TK', 'PU', 'DO', 'XT', 'XK'], true)) {
            return 'FO-09';
        }
        if (in_array($svc, ['V1', 'V2', 'V3'], true)) {
            return 'FO-14';
        }
        if (in_array($svc, ['BR', 'BK'], true)) {
            return 'HK-03';
        }
        if ($svc === 'BF' && $r->bill_svc === 'RM') {
            return 'FB-01';
        }
        if (in_array($svc, ['AL', 'BD', 'BF', 'BU', 'BE'], true) && $r->bill_svc !== 'RM' && $r->outlet === 'RC') {
            return 'FB-02';
        }
        if ($svc === 'RF' && $fb) {
            return 'FB-03';
        }
        if (in_array($svc, ['RB', 'CB', 'PC'], true) && $fb) {
            return 'FB-04';
        }
        if ($r->dept === 'FB' && $fb && ! in_array($svc, ['RF', 'RB', 'BF', 'MR', 'BT', 'CB', 'PC', 'WD', 'BQ', 'SM'], true)) {
            return 'FB-06';
        }
        if (in_array($svc, ['FU', 'HA', 'TG', 'DN', 'HN', 'LH', 'MR', 'WS'], true)) {
            return 'MC-01';
        }
        if (in_array($svc, ['MC', 'BH', 'IS', 'TT'], true)) {
            return 'MC-02';
        }
        if (! in_array($svc, self::KNOWN_SERVICE_CODES, true)) {
            return 'FO-11';
        }

        return 'OTHER';
    }

    private static function revenueItems(): array
    {
        $i = fn (string $code, string $label, string $group) => ['code' => $code, 'label' => $label, 'style' => '', 'group' => $group];
        $h = fn (string $code, string $label) => ['code' => $code, 'label' => $label, 'style' => 'bold', 'group' => null];

        return [
            $h('FO-SUM', 'DOANH THU FO'),
            $i('FO-01', 'Tiền Phòng', 'FO'), $i('FO-02', 'Phòng Nghỉ Giờ', 'FO'), $i('FO-03', 'Thêm Giường', 'FO'),
            $i('FO-04', 'Phụ Thu Thêm Người', 'FO'), $i('FO-05', 'Giường Xô-pha', 'FO'),
            $i('FO-06', 'Phụ thu nhận phòng sớm', 'FO'), $i('FO-07', 'Phụ thu trả phòng trễ', 'FO'),
            $i('FO-08', 'Upselling', 'FO'), $i('FO-09', 'Tour & xe', 'FO'),
            $i('FO-10', 'Refund-Transfer Deposit', 'FO'), $i('FO-11', 'Miscell', 'FO'),
            $i('FO-12', 'Doanh thu khác', 'FO'), $i('FO-13', 'Giường nội bộ', 'FO'), $i('FO-14', 'Mã VIP', 'FO'),
            $h('HK-SUM', 'DOANH THU HK'),
            $i('HK-01', 'Minibar', 'HK'), $i('HK-02', 'Giặt Ủi', 'HK'), $i('HK-03', 'Hàng Bể Vỡ', 'HK'),
            $h('FB-SUM', 'DOANH THU FB'),
            $i('FB-01', 'Ăn sáng tách gói', 'FB'), $i('FB-02', 'Ăn sáng bán lẻ', 'FB'), $i('FB-03', 'Thức ăn', 'FB'),
            $i('FB-04', 'Đồ uống', 'FB'), $i('FB-05', 'Set menu', 'FB'), $i('FB-06', 'F&B khác', 'FB'),
            $h('MC-SUM', 'DOANH THU MICE'),
            $i('MC-01', 'Hội nghị & Tiệc', 'MC'), $i('MC-02', 'MICE khác', 'MC'),
            $h('TOTAL', 'TỔNG DOANH THU'),
            $i('SC', 'Phí phục vụ', 'TAX'), $i('ST', 'Thuế TTĐB', 'TAX'), $i('VAT', 'Thuế GTGT (VAT)', 'TAX'),
            $i('PAID', 'Dịch vụ đã thanh toán', 'TAX'), $i('UNPAID', 'Dịch vụ chưa thanh toán', 'TAX'),
        ];
    }

    /* ------------------------------------------------------------------ */

    private function revenueCodes(): array
    {
        $value = DB::table('hotel_configs')->whereRaw('LOWER(name) = ?', ['revenue'])->value('value');
        $list = array_filter(array_map(fn ($c) => strtoupper(trim($c)), explode(',', (string) ($value ?: self::DEFAULT_REVENUE_CODES))));

        return array_values($list) ?: explode(',', self::DEFAULT_REVENUE_CODES);
    }

    private function operationDate(): ?Carbon
    {
        $value = DB::table('hotel_configs')->whereRaw('LOWER(name) = ?', ['operationdate'])->value('value');
        if (! $value || ! preg_match('/^\d{4}[\/-]\d{2}[\/-]\d{2}/', trim((string) $value))) {
            return null;
        }

        return Carbon::parse(str_replace('/', '-', substr(trim((string) $value), 0, 10)))->startOfDay();
    }

    private function range(string $from, string $to, bool $limit = true): array
    {
        $a = Carbon::parse($from)->startOfDay();
        $b = Carbon::parse($to)->startOfDay();
        if ($b->lt($a)) {
            $b = $a->copy();
        }
        if ($limit && $a->diffInDays($b) + 1 > self::MAX_DAYS) {
            throw new \InvalidArgumentException('Chỉ xem được tối đa '.self::MAX_DAYS.' ngày mỗi lần.');
        }

        return [$a, $b];
    }

    private function dayList(Carbon $from, Carbon $to): array
    {
        $days = [];
        for ($c = $from->copy(); $c->lte($to); $c->addDay()) {
            $days[] = $c->toDateString();
        }

        return $days;
    }
}
