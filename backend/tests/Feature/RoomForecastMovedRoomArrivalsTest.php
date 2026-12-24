<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Dòng 625: P.Đến / K.Đến của Dự đoán bán phòng khi chuyển phòng. Phòng gốc tính vào ngày khách đến, phòng do chuyển hoặc
 * tách khách mà có không phải là phòng đến, khách gộp phòng không tính 2 lần.
 */
class RoomForecastMovedRoomArrivalsTest extends TestCase
{
    private const DAY1 = '2031-03-05';

    private const DAY2 = '2031-03-06';

    private const DAY3 = '2031-03-07';

    private const END = '2031-03-09';

    /** Giờ tạo phòng lúc đặt, lúc chuyển lần 1, lúc chuyển lần 2. */
    private const BOOKED = '2026-12-20 08:00:00';

    private const MOVED = '2026-12-20 10:00:00';

    private const MOVED_AGAIN = '2026-12-20 11:00:00';

    private array $room;

    private array $guest;

    private array $guestIds;

    private array $roomNumbers;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL driver required for stored procedure test.');
        }
        DB::beginTransaction();
        DB::statement('SET SESSION foreign_key_checks = 0');
        $this->room = (array) DB::table('booking_rooms as br')->join('bookings as b', 'b.id', '=', 'br.booking_id')
            ->whereNull('br.deleted_at')->whereNull('b.deleted_at')->select('br.*')->first();
        $this->guest = $this->room ? (array) DB::table('booking_room_guests')->first() : [];
        $this->guestIds = DB::table('guests')->limit(4)->pluck('id')->all();
        $this->roomNumbers = DB::table('rooms')->where('is_internal', 0)->where('room_number', 'not like', '0%')->limit(3)->pluck('room_number')->all();
        if (! $this->guest || count($this->guestIds) < 4 || count($this->roomNumbers) < 3) {
            $this->markTestSkipped('Không có dữ liệu đặt phòng để dựng ca kiểm tra.');
        }
        DB::table('bookings')->where('id', $this->room['booking_id'])->update(['status' => 1, 'registration_status_id' => 1]);
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::statement('SET SESSION foreign_key_checks = 1');
        parent::tearDown();
    }

    /** Mỗi ca: các phòng [mã, đến, đi, trạng thái, người lớn, chuyển sang, ngày đến gốc, giờ tạo], khách [phòng, khách, trạng thái, giờ tạo], P.Đến và K.Đến 3 ngày. */
    public static function moves(): array
    {
        [$d1, $d2, $d3, $end] = [self::DAY1, self::DAY2, self::DAY3, self::END];
        $merged = [['A', 0, 100], ['A', 1, 100], ['B', 2, 1], ['B', 3, 1], ['B', 0, 1, self::MOVED], ['B', 1, 1, self::MOVED]];

        return [
            'Chuyển nguyên phòng hôm sau' => [
                [['A', $d1, $d2, 100, 2, 'B'], ['B', $d2, $end, 1, 2, null, $d1, self::MOVED]],
                [['A', 0, 100], ['A', 1, 100], ['B', 0, 1, self::MOVED], ['B', 1, 1, self::MOVED]],
                [1, 0, 0], [2, 0, 0],
            ],
            'Chuyển nguyên phòng ngay trong ngày đến' => [
                [['A', $d1, $d1, 100, 2, 'B'], ['B', $d1, $end, 1, 2, null, $d1, self::MOVED]],
                [['A', 0, 100], ['A', 1, 100], ['B', 0, 1, self::MOVED], ['B', 1, 1, self::MOVED]],
                [1, 0, 0], [2, 0, 0],
            ],
            'Chuyển 2 lần rồi trả phòng' => [
                [['A', $d1, $d2, 100, 2, 'B'], ['B', $d2, $d3, 100, 2, 'C', $d1, self::MOVED], ['C', $d3, $end, 2, 2, null, $d1, self::MOVED_AGAIN]],
                [['A', 0, 100], ['B', 0, 100, self::MOVED], ['C', 0, 2, self::MOVED_AGAIN]],
                [1, 0, 0], [2, 0, 0],
            ],
            'Tách 1 trong 3 khách sang phòng mới hôm sau' => [
                [['A', $d1, $end, 1, 2], ['B', $d2, $end, 1, 1, null, $d1, self::MOVED]],
                [['A', 0, 1], ['A', 1, 1], ['A', 2, 100], ['B', 2, 1, self::MOVED]],
                [1, 0, 0], [3, 0, 0],
            ],
            'Chuyển phòng rồi mới tách khách' => [
                [['A', $d1, $d2, 100, 3, 'B'], ['B', $d2, $end, 1, 2, null, $d1, self::MOVED], ['C', $d3, $end, 1, 1, null, $d1, self::MOVED_AGAIN]],
                [['A', 0, 100], ['A', 1, 100], ['A', 2, 100], ['B', 0, 1, self::MOVED], ['B', 1, 1, self::MOVED], ['B', 2, 100, self::MOVED], ['C', 2, 1, self::MOVED_AGAIN]],
                [1, 0, 0], [3, 0, 0],
            ],
            'Gộp vào phòng đến hôm sau' => [
                [['A', $d1, $d2, 100, 2, 'B'], ['B', $d2, $end, 1, 4]], $merged,
                [1, 1, 0], [2, 2, 0],
            ],
            'Gộp 2 phòng cùng đến 1 ngày, gộp hôm sau' => [
                [['A', $d1, $d2, 100, 2, 'B'], ['B', $d1, $end, 1, 4]], $merged,
                [2, 0, 0], [4, 0, 0],
            ],
            'Gộp 2 phòng ngay trong ngày đến' => [
                [['A', $d1, $d1, 100, 2, 'B'], ['B', $d1, $end, 1, 4]], $merged,
                [2, 0, 0], [4, 0, 0],
            ],
        ];
    }

    #[DataProvider('moves')]
    public function test_only_original_rooms_are_counted_as_arrivals(array $rooms, array $guests, array $arrivals, array $arrivalGuests): void
    {
        $this->seedStay($rooms, $guests);

        $rows = DB::select('CALL rpt_room_forecast(?,?,?,?,?,?,?,?)', [self::DAY1, self::DAY3, '', '', '', 0, 1, '']);
        $this->assertSame($arrivals, array_map('intval', array_column($rows, 'ArrRooms')), 'P.Đến');
        $this->assertSame($arrivalGuests, array_map('intval', array_column($rows, 'ArrAdult')), 'K.Đến');

        // Xem riêng ngày đầu vẫn ra cùng số
        $first = DB::select('CALL rpt_room_forecast(?,?,?,?,?,?,?,?)', [self::DAY1, self::DAY1, '', '', '', 0, 1, ''])[0];
        $this->assertSame([$arrivals[0], $arrivalGuests[0]], [(int) $first->ArrRooms, (int) $first->ArrAdult]);
    }

    public function test_merging_into_a_room_of_another_booking_keeps_both_arrivals(): void
    {
        $other = DB::table('bookings')->where('id', '<>', $this->room['booking_id'])->whereNull('deleted_at')->value('id');
        if (! $other) {
            $this->markTestSkipped('Cần 2 đăng ký.');
        }
        DB::table('bookings')->where('id', $other)->update(['status' => 1, 'registration_status_id' => 1]);
        [$rooms, $guests] = self::moves()['Gộp vào phòng đến hôm sau'];
        $this->seedStay($rooms, $guests);
        DB::table('booking_rooms')->where('id', 'TSTB')->update(['booking_id' => $other]);

        $rows = DB::select('CALL rpt_room_forecast(?,?,?,?,?,?,?,?)', [self::DAY1, self::DAY3, '', '', '', 0, 1, '']);
        $this->assertSame([1, 1, 0], array_map('intval', array_column($rows, 'ArrRooms')));
        $this->assertSame([2, 2, 0], array_map('intval', array_column($rows, 'ArrAdult')));
    }

    private function seedStay(array $rooms, array $guests): void
    {
        foreach ($rooms as $index => $spec) {
            [$code, $arrival, $departure, $status, $adults, $movedTo, $original, $createdAt] = $spec + [5 => null, 6 => null, 7 => self::BOOKED];
            DB::table('booking_rooms')->insert(array_merge($this->room, [
                'id' => "TST$code", 'room_number' => $this->roomNumbers[$index], 'arrival_date' => $arrival, 'actual_arrival_date' => $original ?? $arrival,
                'departure_date' => $departure, 'CheckoutDate' => $departure, 'ActutalNumOfDays' => (strtotime($departure) - strtotime($arrival)) / 86400,
                'status' => $status, 'adults' => $adults, 'children_qty' => 0, 'babies' => 0, 'is_day_use' => 0,
                'move_room' => $movedTo ? "TST$movedTo" : null, 'created_at' => $createdAt, 'deleted_at' => null,
            ]));
        }
        foreach ($guests as $spec) {
            [$code, $guest, $status, $createdAt] = $spec + [3 => self::BOOKED];
            DB::table('booking_room_guests')->insert(array_merge(array_diff_key($this->guest, ['id' => 1]), [
                'booking_room_id' => "TST$code", 'guest_id' => $this->guestIds[$guest], 'status' => $status, 'is_primary' => 0, 'created_at' => $createdAt,
            ]));
        }
    }
}
