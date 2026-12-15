<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemBranch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
            ->limit(200)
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
        return User::query()
            ->where('is_active_user', true)
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('username', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%");
            }))
            ->orderBy('username')
            ->limit(200)
            ->get(['username', 'name'])
            ->map(fn ($user) => [
                'value' => $user->username,
                'label' => trim("{$user->username} - {$user->name}", ' -'),
            ])->all();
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
