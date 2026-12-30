<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemBranch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportLookupController extends Controller
{
    public function index(Request $request, string $lookup)
    {
        $search = trim((string) $request->query('search', ''));
        abort_if(mb_strlen($search) > 100, 422, 'Từ khóa tìm kiếm quá dài.');

        $options = match ($lookup) {
            'areas' => $this->areas(),
            'outlets' => $this->outlets(),
            'companies' => $this->companies($search),
            'markets' => $this->markets($search),
            'report-nationalities' => $this->reportNationalities(),
            'report-guest-types' => $this->reportGuestTypes(),
            'report-customer-sources' => $this->reportCustomerSources(),
            'bookings' => $this->bookings($search),
            'cancelled-bookings' => $this->cancelledBookings($search),
            'rooms' => $this->rooms($search),
            'room-classes' => $this->roomClasses(),
            'registration-statuses' => $this->registrationStatuses(),
            'users' => $this->users($search),
            'hotel-services' => $this->hotelServices($search),
            'revenue-detail-services' => $this->hotelServices($search, includeRoom: true),
            'report-shifts' => $this->distinctServiceBillOptions('Ca'),
            'service-departments' => $this->serviceDepartments(),
            'sale-deposit-shifts' => $this->saleDepositShifts(),
            'sale-deposit-departments' => $this->serviceDepartments(includeReservation: true),
            'rate-codes' => $this->rateCodes($search),
            'branches' => $this->branches($request),
            default => abort(404, 'Danh mục tham số báo cáo không tồn tại.'),
        };

        return response()->json(['success' => true, 'data' => $options]);
    }

    private function areas(): array
    {
        return DB::table('rooms')
            ->whereNotNull('area')
            ->where('area', '<>', '')
            ->distinct()
            ->orderBy('area')
            ->pluck('area')
            ->map(fn ($area) => ['value' => $area, 'label' => $area])
            ->values()
            ->all();
    }

    private function outlets(): array
    {
        return DB::table('outlets')
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderBy('name')
            ->get(['code', 'name'])
            ->map(fn ($outlet) => [
                'value' => $outlet->code,
                'label' => trim("{$outlet->code} - {$outlet->name}", ' -'),
            ])
            ->values()
            ->all();
    }

    private function companies(string $search): array
    {
        return DB::table('companies')
            ->where('is_active', true)
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->limit($search === '' ? 2000 : 500)
            ->get(['id', 'code', 'name'])
            ->map(fn ($company) => [
                'value' => $company->id,
                'label' => trim("{$company->code} - {$company->name}", ' -'),
            ])->all();
    }

    private function markets(string $search): array
    {
        return DB::table('markets')
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            }))
            ->orderBy('code')
            ->limit(200)
            ->get(['id', 'code', 'name'])
            ->map(fn ($market) => [
                'value' => $market->id,
                'label' => trim("{$market->code} - {$market->name}", ' -'),
            ])->all();
    }

    private function bookings(string $search): array
    {
        return DB::table('bookings')
            ->whereNull('deleted_at')
            ->whereIn('status', [0, 1, 2])
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('id', 'like', "%{$search}%")
                    ->orWhere('booking_name', 'like', "%{$search}%")
                    ->orWhere('external_booking_code', 'like', "%{$search}%");
            }))
            ->orderByDesc('arrival_date')
            ->limit(200)
            ->get(['id', 'booking_name', 'arrival_date'])
            ->map(fn ($booking) => [
                'value' => $booking->id,
                'label' => "{$booking->id} - {$booking->booking_name} ({$booking->arrival_date})",
            ])->all();
    }

    private function cancelledBookings(string $search): array
    {
        return DB::table('bookings')
            ->whereNull('deleted_at')
            ->where('status', 3)
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('id', 'like', "%{$search}%")
                    ->orWhere('booking_name', 'like', "%{$search}%")
                    ->orWhere('external_booking_code', 'like', "%{$search}%");
            }))
            ->orderByDesc('arrival_date')
            ->limit(200)
            ->get(['id', 'booking_name', 'arrival_date'])
            ->map(fn ($booking) => [
                'value' => $booking->id,
                'label' => "{$booking->id} - {$booking->booking_name} ({$booking->arrival_date})",
            ])->all();
    }

    private function roomClasses(): array
    {
        return DB::table('room_classes')
            ->where('is_active', true)
            ->orderBy('orders')
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn ($roomClass) => [
                'value' => $roomClass->id,
                'label' => trim("{$roomClass->code} - {$roomClass->name}", ' -'),
            ])->all();
    }

    private function rooms(string $search): array
    {
        return DB::table('rooms')
            ->whereNotNull('room_number')
            ->where('room_number', '<>', '')
            ->when($search !== '', fn ($query) => $query->where('room_number', 'like', "%{$search}%"))
            ->orderBy('room_number')
            ->limit(500)
            ->pluck('room_number')
            ->map(fn ($roomNumber) => [
                'value' => $roomNumber,
                'label' => $roomNumber,
            ])->all();
    }

    private function registrationStatuses(): array
    {
        return DB::table('registration_statuses')
            ->whereNotNull('booking_status_id')
            ->where('is_hidden', false)
            ->orderBy('order_index')
            ->orderBy('name')
            ->get(['booking_status_id', 'name', 'vietnamese'])
            ->map(fn ($status) => [
                'value' => $status->booking_status_id,
                'label' => $status->vietnamese ?: $status->name,
            ])->all();
    }

    private function users(string $search): array
    {
        $optionsByKey = [];
        $systemUsers = User::query()
            ->where('is_active_user', true)
            ->orderBy('username')
            ->limit(500)
            ->get(['username', 'name']);

        foreach ($systemUsers as $user) {
            $username = trim((string) ($user->username ?? ''));
            if ($username === '') {
                continue;
            }
            $optionsByKey[strtolower($username)] = [
                'value' => $username,
                'label' => trim("{$username} - {$user->name}", ' -'),
            ];
        }

        // Include branch-level historical usernames (e.g. legacy SSMS staff / channels)
        // missing from mysql_system so filters match sp_039/sp_094/sp_246/sp_134/sp_068.
        $branchUsernames = [];
        $collectColumn = static function (string $table, string $column) use (&$branchUsernames): void {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                return;
            }
            $values = DB::table($table)
                ->whereNotNull($column)
                ->where($column, '<>', '')
                ->distinct()
                ->limit(250)
                ->pluck($column);
            foreach ($values as $value) {
                $trimmed = trim((string) $value);
                if ($trimmed !== '') {
                    $branchUsernames[strtolower($trimmed)] = $trimmed;
                }
            }
        };

        try {
            $collectColumn('service_bills', 'Username');
            $collectColumn('service_bills', 'CreatedUser');
            $collectColumn('payments', 'created_by');
            $collectColumn('payments', 'username');
            $collectColumn('bookings', 'created_by');
            $collectColumn('booking_rooms', 'created_by');
            $collectColumn('booking_rooms', 'updated_by');
            $collectColumn('room_locks', 'username');
            $collectColumn('noshow_logs', 'username');
        } catch (\Throwable) {
            // Keep lookup resilient when called against minimal test schemas.
        }

        $missingKeys = array_diff(array_keys($branchUsernames), array_keys($optionsByKey));
        if ($missingKeys !== []) {
            $inactiveNames = User::query()
                ->whereIn('username', array_values(array_intersect_key($branchUsernames, array_flip($missingKeys))))
                ->pluck('name', 'username')
                ->all();
            $inactiveByLower = [];
            foreach ($inactiveNames as $uName => $displayName) {
                $inactiveByLower[strtolower((string) $uName)] = (string) $displayName;
            }

            foreach ($missingKeys as $lowerKey) {
                $rawUsername = $branchUsernames[$lowerKey];
                $display = trim((string) ($inactiveByLower[$lowerKey] ?? ''));
                $optionsByKey[$lowerKey] = [
                    'value' => $rawUsername,
                    'label' => $display !== '' ? trim("{$rawUsername} - {$display}", ' -') : $rawUsername,
                ];
            }
        }

        $options = array_values($optionsByKey);
        if ($search !== '') {
            $needle = mb_strtolower($search, 'UTF-8');
            $options = array_values(array_filter($options, static function (array $item) use ($needle): bool {
                return str_contains(mb_strtolower($item['value'], 'UTF-8'), $needle)
                    || str_contains(mb_strtolower($item['label'], 'UTF-8'), $needle);
            }));
        }

        usort($options, static fn (array $left, array $right): int => strcasecmp($left['value'], $right['value']));

        return array_slice($options, 0, 500);
    }

    private function reportNationalities(): array
    {
        return DB::table('nationalities')
            ->whereNotNull('nationality_id')
            ->where('nationality_id', '<>', '')
            ->orderBy('nationality_name')
            ->orderBy('id')
            ->get(['nationality_id', 'nationality_name', 'nationality_name_en'])
            ->unique('nationality_id')
            ->map(fn ($item) => [
                'value' => $item->nationality_id,
                'label' => $item->nationality_name ?: ($item->nationality_name_en ?: $item->nationality_id),
            ])
            ->values()
            ->all();
    }

    private function reportGuestTypes(): array
    {
        return DB::table('guest_types')
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($type) => ['value' => (string) $type->id, 'label' => $type->name])
            ->all();
    }

    private function reportCustomerSources(): array
    {
        return DB::table('customer_sources')
            ->orderBy('code')
            ->orderBy('id')
            ->get(['id', 'code', 'name'])
            ->map(fn ($source) => [
                'value' => $source->id,
                'label' => trim("{$source->code} - {$source->name}", ' -'),
            ])
            ->all();
    }

    private function hotelServices(string $search, bool $includeRoom = false): array
    {
        $options = DB::table('hotel_services')
            ->where('is_active', true)
            ->when(! $includeRoom, fn ($query) => $query->where('code', '<>', 'RM'))
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->limit(500)
            ->get(['code', 'name'])
            ->map(fn ($service) => [
                'value' => $service->code,
                'label' => trim("{$service->code} - {$service->name}", ' -'),
            ])->all();

        if ($includeRoom && ! collect($options)->contains('value', 'BS')) {
            $options[] = [
                'value' => 'BS',
                'label' => 'BS - Breakfast (bán lẻ)',
            ];
        }

        return $options;
    }

    private function saleDepositShifts(): array
    {
        return DB::table('shifts')
            ->whereNotNull('name')
            ->where('name', '<>', '')
            ->orderBy('id')
            ->get(['name', 'start_time', 'end_time'])
            ->unique('name')
            ->map(fn ($shift) => [
                'value' => $shift->name,
                'label' => $shift->name,
                'start_time' => $shift->start_time,
                'end_time' => $shift->end_time,
            ])
            ->values()
            ->all();
    }

    private function serviceDepartments(bool $includeReservation = false): array
    {
        $fromDepartments = DB::table('departments')
            ->whereNotNull('code')
            ->where('code', '<>', '')
            ->where(function ($query) use ($includeReservation): void {
                $query->where('show', 1);
                if ($includeReservation) {
                    $query->orWhere('code', 'MR');
                }
            })
            ->orderBy('id')
            ->get(['code', 'name'])
            ->map(fn ($d) => [
                'value' => $d->code,
                'label' => trim("{$d->code} - {$d->name}", ' -'),
            ])
            ->all();

        $fromBills = $this->distinctServiceBillOptions('DepartmentId');
        $existing = collect($fromDepartments)->pluck('value')->all();

        foreach ($fromBills as $billDept) {
            if (! in_array($billDept['value'], $existing, true)) {
                $fromDepartments[] = $billDept;
            }
        }

        return $fromDepartments;
    }

    private function distinctServiceBillOptions(string $column): array
    {
        return DB::table('service_bills')
            ->whereNotNull($column)
            ->where($column, '<>', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->map(fn ($value) => ['value' => $value, 'label' => $value])
            ->values()
            ->all();
    }

    private function rateCodes(string $search): array
    {
        return DB::table('room_rate_codes')
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('Ma', 'like', "%{$search}%")
                    ->orWhere('Description', 'like', "%{$search}%");
            }))
            ->orderBy('Ma')
            ->get(['Ma', 'Description'])
            ->map(fn ($rc) => [
                'value' => $rc->Ma,
                'label' => trim("{$rc->Ma} - {$rc->Description}", ' -'),
            ])
            ->all();
    }

    private function branches(Request $request): array
    {
        $user = $request->user();
        if (! $user) {
            return [];
        }

        $configuredBranchCodes = array_keys(config('database_domains.branch_connections', []));
        $branches = SystemBranch::query()
            ->where('is_active', true)
            ->whereIn('code', $configuredBranchCodes)
            ->get(['id'])
            ->filter(fn (SystemBranch $branch): bool => $user->hasBranchAccess((int) $branch->id));

        if ($branches->isEmpty()) {
            return [];
        }

        return [
            ['value' => '__current__', 'label' => 'Chi nhánh hiện tại'],
            ['value' => '__all__', 'label' => 'Tất cả chi nhánh'],
        ];
    }
}
