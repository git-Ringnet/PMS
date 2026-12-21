<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ExpectedRoomRevenueSplitBillTest extends TestCase
{
    public function test_split_room_bill_does_not_repeat_the_nightly_rate(): void
    {
        $schema = getenv('PMS_REPORT_QA_SCHEMA');
        if (!$schema) {
            $this->markTestSkipped('Set PMS_REPORT_QA_SCHEMA to an isolated local pms_qa44_* schema with the D350 procedure.');
        }
        $this->assertMatchesRegularExpression('/^pms_qa44_[a-z0-9_]+$/D', $schema);
        $connection = config('database.connections.mysql');
        $this->assertContains($connection['host'], ['127.0.0.1', 'localhost', '::1']);
        config(['database.connections.d350_qa' => array_replace($connection, [
            'database' => $schema, 'url' => null, 'read' => null, 'write' => null,
        ])]);
        $db = DB::connection('d350_qa');
        $this->assertSame($schema, $db->selectOne('SELECT DATABASE() AS name')->name);
        $day = '2031-04-20';
        $roomId = 'QA-D350';
        $db->beginTransaction();
        try {
            $booking = $db->table('bookings')->insertGetId([
                'booking_name' => 'QA-D350', 'booking_date' => $day, 'created_by' => 'QA',
                'arrival_date' => $day, 'departure_date' => '2031-04-21', 'status' => 1,
            ]);
            $db->table('booking_rooms')->insert([
                'id' => $roomId, 'room_number' => 'QA350', 'booking_id' => $booking,
                'arrival_date' => $day, 'departure_date' => '2031-04-21',
                'ActutalNumOfDays' => 1, 'rate' => 650000, 'status' => 1,
            ]);
            $read = static function (string $date) use ($db): array {
                return collect($db->select('CALL rpt_expected_room_revenue_night_audit(?)', [$date]))
                    ->where('Room', 'QA350')->map(fn ($row) => [$row->ServiceId, (float) $row->RateTotal])
                    ->values()->all();
            };
            $db->table('booking_room_services')->insert([
                'booking_room_id' => $roomId, 'service_code' => 'EB', 'service_date' => $day,
                'quantity' => 1, 'rate' => 100000, 'total_amount' => 100000,
            ]);
            $expected = [['RM', 650000.0], ['EB', 100000.0]];
            $this->assertSame($expected, $read($day));
            $bill = $db->table('service_bills')->insertGetId([
                'Date' => $day, 'OpenTime' => '10:00', 'Guest' => 'QA',
                'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Username' => 'QA',
                'RentalRoomId1' => $roomId, 'Amount' => 650000, 'Edit' => 0,
            ], 'Ma');
            foreach ([400000, 250000] as $i => $amount) {
                $db->table('service_bill_details')->insert([
                    'BillServiceId' => $bill, 'Ma' => $i + 1, 'DepartmentId' => 'FO',
                    'ServiceId' => 'RM', 'Amount' => $amount,
                ]);
            }
            // Without a night record the detail amounts are still additive.
            $this->assertSame($expected, $read($day));
            $db->table('room_night_bills')->insert([
                'bill_id' => $bill, 'date' => $day, 'rate' => 650000, 'is_room_night' => 1,
            ]);
            $this->assertSame($expected, $read($day));
            $this->assertSame([], $read('2031-04-21'));
            $db->table('room_night_bills')->where('bill_id', $bill)->update(['rate' => 0]);
            $this->assertSame([['RM', 0.0], ['EB', 100000.0]], $read($day));
        } finally {
            $db->rollBack();
            DB::purge('d350_qa');
        }
    }
}
