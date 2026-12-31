<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Booker;
use App\Models\Company;
use App\Models\Guest;
use App\Models\CustomerSource;
use App\Models\Market;
use App\Models\RegistrationStatus;
use App\Models\HotelSetting;
use App\Models\RoomClass;
use App\Models\RoomRateCode;
use App\Models\User;
use App\Services\GeneralSearchProjectionService;
use App\Services\StayStatusFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/** API for three Common Search tabs; a Laravel/MySQL implementation, not a legacy SP port. */
class GeneralSearchController extends Controller
{
    public function __construct(
        private readonly GeneralSearchProjectionService $projection,
        private readonly StayStatusFilter $stayStatus,
    ) {}

    public function options()
    {
        return response()->json(['success' => true, 'data' => [
            'room_classes' => RoomClass::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'rate_codes' => RoomRateCode::query()->selectRaw('Ma as id, Ma as code, Description as name')->orderBy('Ma')->get(),
            'users' => User::where('is_active_user', true)->orderBy('name')->get(['id', 'name', 'username']),
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'markets' => Market::orderBy('name')->get(['id', 'name']),
            'registration_statuses' => RegistrationStatus::orderBy('name')->get(['id', 'booking_status_id', 'name', 'color']),
            'customer_sources' => CustomerSource::orderBy('name')->get(['id', 'name']),
            'bookers' => Booker::orderBy('name')->get(['id', 'name']),
        ]]);
    }

    /** Lightweight type-ahead for the displayed booking code (for example GAL1). */
    public function suggestions(Request $request)
    {
        $term = trim((string) $request->validate(['q' => 'required|string|min:1|max:100'])['q']);
        $prefix = HotelSetting::bookingCodePrefix();
        $upperTerm = strtoupper($term);
        $query = Booking::query()->select(['id', 'booking_name', 'external_booking_code', 'arrival_date'])
            ->orderByDesc('id');

        $query->where(function (Builder $where) use ($term, $upperTerm, $prefix) {
            // This input is explicitly "Mã BK", so never suggest a booking
            // merely because a guest/contact name happens to contain a letter.
            $where->where('external_booking_code', 'like', "%{$term}%");
            $numericId = preg_replace('/[^0-9]/', '', $term);
            if ($numericId !== '') $where->orWhere('id', (int) $numericId);
            // The prefix is an accessor, not a database column.  If the user
            // types its first characters (G/GA/GAL), every current prefix code
            // is a valid suggestion, so include them and cap to eight rows.
            if (str_starts_with($prefix, $upperTerm) || str_starts_with($upperTerm, $prefix)) $where->orWhereRaw('1 = 1');
        });

        return response()->json(['success' => true, 'data' => $query->limit(8)->get()->map(fn (Booking $booking) => [
            'id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'booking_name' => $booking->booking_name,
            'reference_code' => $booking->external_booking_code,
            'arrival_date' => $booking->arrival_date?->toDateString(),
        ])]);
    }

    public function index(Request $request)
    {
        // Query-string values arrive as strings ("true"/"false"). Normalize
        // before validation so opening the screen with its default false value
        // does not reject every search request.
        $request->merge([
            'use_date' => filter_var($request->input('use_date', false), FILTER_VALIDATE_BOOLEAN),
        ]);

        $data = $request->validate([
            'tab' => 'nullable|in:booking,room,guest', 'from_date' => 'nullable|date', 'to_date' => 'nullable|date',
            'use_date' => 'nullable|boolean', 'search' => 'nullable|string|max:255', 'status' => 'nullable|string|max:50',
            'rate_code_id' => 'nullable|string|max:50', 'room_class_id' => 'nullable|integer', 'original_room_class_id' => 'nullable|integer',
            'created_by_user_id' => 'nullable|integer', 'sort_by' => 'nullable|string|max:40', 'sort_dir' => 'nullable|in:asc,desc',
            'booking_code' => 'nullable|string|max:50', 'reference_code' => 'nullable|string|max:100',
            'booking_name' => 'nullable|string|max:255', 'contact' => 'nullable|string|max:100',
            'company_id' => 'nullable|integer', 'market_id' => 'nullable|integer', 'registration_status_id' => 'nullable|integer',
            'booker_id' => 'nullable|integer', 'customer_source_id' => 'nullable|integer', 'booking_date' => 'nullable|date',
            'sales_person' => 'nullable|string|max:100',
            'stay_status' => ['nullable', 'string', 'max:100', fn ($attr, $value, $fail) => collect(explode(',', (string) $value))->every(fn ($v) => in_array(trim($v), StayStatusFilter::CATEGORIES, true)) || $fail('Tình trạng lưu trú không hợp lệ.')],
            'per_page' => 'nullable|integer|min:10|max:200', 'page' => 'nullable|integer|min:1',
            // Dòng 659: điều kiện riêng của tab Phòng và tab Khách
            'room_number' => 'nullable|string|max:20', 'guest_name' => 'nullable|string|max:200',
            'guest_id_number' => 'nullable|string|max:50', 'guest_phone' => 'nullable|string|max:30',
            'guest_email' => 'nullable|string|max:150', 'guest_nationality' => 'nullable|string|max:50',
            'guest_province' => 'nullable|string|max:100', 'guest_dob' => 'nullable|date',
        ]);

        return match ($data['tab'] ?? 'booking') {
            'room' => $this->rooms($data), 'guest' => $this->guests($data), default => $this->bookings($data),
        };
    }

    private function bookings(array $data)
    {
        // Dòng 408: tab Đăng ký lấy theo bảng bookings, kể cả booking chưa lấy phòng.
        // Điều kiện phòng chỉ áp dụng khi người dùng lọc theo thông tin phòng.
        $query = Booking::with($this->bookingRelations())
            ->where('is_service_only', false)
            ->where(fn (Builder $bookings) => $bookings->whereDoesntHave('bookingRooms')
                ->orWhereHas('bookingRooms', fn (Builder $rooms) => $rooms->stayOnly()));
        // Dòng 451: lọc tình trạng lưu trú thì ngày tìm áp theo từng phòng (đến/đi/hủy...),
        // không lọc theo ngày của booking nữa.
        $stayStatus = $data['stay_status'] ?? '';
        if ($this->hasRoomFilters($data)) {
            $query->whereHas('bookingRooms', function (Builder $rooms) use ($data, $stayStatus) {
                $this->applyRoomFilters($rooms, $stayStatus !== '' ? $data : array_merge($data, ['use_date' => false]));
                $this->excludeCancelledRoomsOfActiveBookings($rooms, $data);
            });
        }
        if ($stayStatus === '' && ($data['use_date'] ?? false) && ($data['from_date'] ?? null) && ($data['to_date'] ?? null)) {
            $query->whereDate('arrival_date', '<=', $data['to_date'])->whereDate('departure_date', '>=', $data['from_date']);
        }
        $this->applyBookingFilters($query, $data);
        $this->applyBookingSearch($query, $data['search'] ?? '');
        $this->applySort($query, $data, ['booking_code' => 'id', 'arrival_date' => 'arrival_date', 'departure_date' => 'departure_date', 'nights' => 'num_of_days', 'booking_date' => 'booking_date', 'created_at' => 'created_at'], 'id');

        $page = $query->paginate($data['per_page'] ?? 50);
        return response()->json(['success' => true, 'data' => $page->through(fn (Booking $booking) => $this->projection->bookingRow($booking))]);
    }

    private function rooms(array $data)
    {
        // Paginate booking groups, not individual rooms: a booking must never
        // be split over two pages in the Room tab.
        $roomConditions = function (Builder $rooms) use ($data) {
            $rooms->where('status', '!=', BookingRoom::STATUS_MOVED);
            $this->applyRoomFilters($rooms, $data);
            $this->applyRoomSearch($rooms, $data['search'] ?? '');
            $this->excludeCancelledRoomsOfActiveBookings($rooms, $data);
            if (($data['guest_name'] ?? '') !== '') {
                $rooms->whereHas('guests.guest', fn (Builder $guests) => $this->applyGuestFilters($guests, $data));
            }
        };
        $query = Booking::with($this->bookingRelations())->whereHas('bookingRooms', $roomConditions);
        $this->applyBookingFilters($query, $data);
        // Dòng 410: ngoài số booking, đếm thêm tổng số phòng của toàn bộ kết quả.
        $roomTotal = BookingRoom::query()->whereIn('booking_id', (clone $query)->setEagerLoads([])->select('bookings.id'))
            ->where($roomConditions)->count();
        $this->applySort($query, $data, ['arrival_date' => 'arrival_date', 'departure_date' => 'departure_date', 'nights' => 'num_of_days'], 'arrival_date');

        $page = $query->paginate($data['per_page'] ?? 50);
        // Tình trạng lưu trú / số phòng / tên khách: phòng hiển thị lấy bằng cùng câu SQL với điều kiện chọn booking.
        $needsSqlMatch = collect(['stay_status', 'room_number', 'guest_name'])->contains(fn ($key) => ($data[$key] ?? '') !== '');
        $matchedRoomIds = !$needsSqlMatch ? null : BookingRoom::query()
            ->whereIn('booking_id', $page->getCollection()->pluck('id'))
            ->where($roomConditions)
            ->pluck('id')->flip();
        $groups = $page->getCollection()->map(function (Booking $booking) use ($data, $matchedRoomIds) {
            $rooms = $booking->bookingRooms->filter(fn (BookingRoom $room) => $this->roomMatches($room->setRelation('booking', $booking), $data)
                && ($matchedRoomIds === null || $matchedRoomIds->has($room->id)));
            $sort = $data['sort_by'] ?? 'arrival_date';
            if (in_array($sort, ['room_number', 'arrival_date', 'departure_date', 'nights', 'rate'], true)) {
                $rooms = ($data['sort_dir'] ?? 'desc') === 'asc' ? $rooms->sortBy($sort) : $rooms->sortByDesc($sort);
            }
            return $this->projection->roomGroupRow($booking, $rooms->values());
        })->values();
        $page->setCollection($groups);
        return response()->json(['success' => true, 'data' => array_merge($page->toArray(), ['room_total' => $roomTotal])]);
    }

    private function guests(array $data)
    {
        $query = BookingRoomGuest::query()->select('booking_room_guests.*')->join('guests', 'guests.id', '=', 'booking_room_guests.guest_id')
            ->with(['guest', 'bookingRoom.booking.company', 'bookingRoom.roomClass'])
            ->whereHas('bookingRoom', fn (Builder $rooms) => $this->applyGuestRoomFilters($rooms, $data));
        $query->whereHas('bookingRoom.booking', fn (Builder $booking) => $this->applyBookingFilters($booking, $data));
        $this->applyGuestSearch($query, $data['search'] ?? '');
        $query->whereHas('guest', fn (Builder $guests) => $this->applyGuestFilters($guests, $data));
        $adults = $query->get()->map(fn (BookingRoomGuest $assignment) => $this->projection->guestRow($assignment));

        // Legacy sp_043 returns both adults and children.  The Laravel schema
        // keeps children in booking_children, so merge them into one result.
        $childrenQuery = BookingChild::with(['booking.company', 'bookingRoom.roomClass'])
            ->whereNotNull('booking_room_id')
            ->whereHas('bookingRoom', fn (Builder $rooms) => $this->applyGuestRoomFilters($rooms, $data));
        $childrenQuery->whereHas('booking', fn (Builder $booking) => $this->applyBookingFilters($booking, $data));
        $this->applyGuestFilters($childrenQuery, $data);
        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $childrenQuery->where(function (Builder $where) use ($search) {
                foreach (['full_name', 'phone', 'email', 'passport_number', 'id_number'] as $column) $where->orWhere($column, 'like', "%{$search}%");
            });
        }
        $children = $childrenQuery->get()->map(fn (BookingChild $child) => $this->projection->childRow($child));

        $rows = $adults->concat($children);
        $sort = $data['sort_by'] ?? 'guest_name';
        if (in_array($sort, ['guest_name', 'arrival_date', 'departure_date', 'nights', 'room_number', 'booking_code'], true)) {
            $rows = ($data['sort_dir'] ?? 'asc') === 'desc' ? $rows->sortByDesc($sort) : $rows->sortBy($sort);
        }
        $perPage = $data['per_page'] ?? 50;
        $currentPage = (int) ($data['page'] ?? 1);
        $page = new LengthAwarePaginator($rows->forPage($currentPage, $perPage)->values(), $rows->count(), $perPage, $currentPage, [
            'path' => $requestPath = request()->url(), 'query' => request()->query(),
        ]);

        return response()->json(['success' => true, 'data' => $page]);
    }

    /**
     * Dòng 355: chi tiết khách và lịch sử lưu trú khi chọn một dòng ở tab Khách.
     * GET /general-search/guests/{guest}/history
     */
    public function guestHistory($guestId)
    {
        $guest = Guest::find($guestId);
        if (!$guest) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy khách.'], 404);
        }

        $statusLabels = [
            BookingRoom::STATUS_BOOKED => 'Đặt trước',
            BookingRoom::STATUS_CHECKED_IN => 'Đang ở',
            BookingRoom::STATUS_CHECKED_OUT => 'Đã trả phòng',
            BookingRoom::STATUS_CANCELLED => 'Đã hủy',
            BookingRoom::STATUS_NOSHOW => 'No show',
            BookingRoom::STATUS_MOVED => 'Đã chuyển phòng',
        ];

        $stays = BookingRoomGuest::where('guest_id', $guest->id)
            ->with(['bookingRoom' => fn ($q) => $q->withTrashed(), 'bookingRoom.booking.company', 'bookingRoom.roomClass'])
            ->get()
            ->filter(fn (BookingRoomGuest $link) => $link->bookingRoom)
            ->map(function (BookingRoomGuest $link) use ($statusLabels) {
                $room = $link->bookingRoom;
                $booking = $room->booking;
                $status = (int) $room->status;

                return [
                    'booking_room_id' => $room->id,
                    'booking_id' => $booking?->id,
                    'booking_code' => $booking?->booking_code,
                    'booking_name' => $booking?->booking_name,
                    'company' => $booking?->company?->name,
                    'room_number' => $room->room_number,
                    'room_class' => $room->roomClass?->name,
                    'arrival_date' => $room->arrival_date?->toDateString(),
                    'departure_date' => $room->departure_date?->toDateString(),
                    'nights' => $room->arrival_date && $room->departure_date ? (int) $room->arrival_date->diffInDays($room->departure_date) : 0,
                    'rate' => (float) ($room->rate ?? 0),
                    'rate_code' => $room->rate_code,
                    'status' => $status,
                    'status_label' => $statusLabels[$status] ?? (string) $status,
                    'is_primary' => (bool) $link->is_primary,
                ];
            })
            ->sortByDesc(fn ($stay) => $stay['arrival_date'] . '|' . $stay['booking_room_id'])
            ->values();

        // Lượt lưu trú thực tế: bỏ phòng đã hủy / noshow / đã chuyển sang phòng khác
        $counted = $stays->whereIn('status', [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN, BookingRoom::STATUS_CHECKED_OUT]);
        $stayed = $stays->whereIn('status', [BookingRoom::STATUS_CHECKED_IN, BookingRoom::STATUS_CHECKED_OUT]);

        return response()->json([
            'success' => true,
            'data' => [
                'guest' => [
                    'id' => $guest->id,
                    'full_name' => $guest->full_name,
                    'title' => $guest->title,
                    'gender' => $guest->gender,
                    'dob' => $guest->dob?->toDateString(),
                    'nationality' => $guest->nationality_code,
                    'id_type' => $guest->id_type,
                    'id_number' => $guest->id_number,
                    'passport_number' => $guest->passport_number,
                    'phone' => $guest->phone,
                    'email' => $guest->email,
                    'address' => $guest->address,
                    'province' => $guest->province,
                    'guest_type' => $guest->guest_type,
                    'visa_no' => $guest->visa_no,
                    'visa_expiry_date' => $guest->visa_expiry_date?->toDateString(),
                    'note' => $guest->note,
                    'avatar' => $guest->avatar,
                ],
                'summary' => [
                    'total_bookings' => $counted->pluck('booking_id')->unique()->count(),
                    'total_nights' => $stayed->sum('nights'),
                    'last_arrival_date' => $stayed->max('arrival_date'),
                ],
                'stays' => $stays,
            ],
        ]);
    }

    private function bookingRelations(): array
    {
        return [
            'company', 'market', 'registrationStatus', 'creator', 'payments',
            'bookingRooms' => fn ($rooms) => $rooms->stayOnly(),
            'bookingRooms.roomClass', 'bookingRooms.originalRoomClass', 'bookingRooms.guests.guest',
            'bookingRooms.services', 'bookingRooms.serviceBills', 'bookingRooms.currentServiceBills', 'bookingRooms.children.breakfastDetails',
        ];
    }

    private function hasRoomFilters(array $data): bool
    {
        return ($data['status'] ?? '') !== '' || ($data['stay_status'] ?? '') !== '' || ($data['rate_code_id'] ?? null)
            || ($data['room_class_id'] ?? null) || ($data['original_room_class_id'] ?? null);
    }

    /**
     * Dòng 409/410: booking tình trạng 0,1,2,4 không lấy phòng đã hủy (status = 3).
     * Dòng 451: trừ khi người dùng lọc đúng tình trạng "Đã hủy".
     */
    private function excludeCancelledRoomsOfActiveBookings(Builder $rooms, array $data): void
    {
        if ($this->staysInclude($data, 'cancel')) return;
        $rooms->where(fn (Builder $where) => $where->where('booking_rooms.status', '!=', BookingRoom::STATUS_CANCELLED)
            ->orWhereHas('booking', fn (Builder $booking) => $booking->where('status', Booking::STATUS_DELETED)));
    }

    /** Tab Khách: như tab Phòng/Đăng ký (và sp_043 cũ), không lấy khách của phòng đã hủy. */
    private function applyGuestRoomFilters(Builder $rooms, array $data): void
    {
        $this->applyRoomFilters($rooms, $data);
        $this->excludeCancelledRoomsOfActiveBookings($rooms, $data);
    }

    /** Dòng 659: điều kiện theo thông tin khách, dùng cho bảng guests và booking_children. */
    private function applyGuestFilters(Builder $query, array $data): void
    {
        foreach ([
            'guest_name' => ['full_name'], 'guest_id_number' => ['id_number', 'passport_number'], 'guest_phone' => ['phone'],
            'guest_email' => ['email'], 'guest_nationality' => ['nationality_code'], 'guest_province' => ['province'],
        ] as $input => $columns) {
            $this->applyLikeSearch($query, $data[$input] ?? '', array_map(fn ($column) => $query->qualifyColumn($column), $columns));
        }
        if ($data['guest_dob'] ?? null) $query->whereDate($query->qualifyColumn('dob'), $data['guest_dob']);
    }

    private function applyRoomFilters(Builder $query, array $data): void
    {
        $query->stayOnly();
        // Số phòng: khớp phòng hiện tại hoặc phòng trước khi chuyển (tab Phòng hiển thị số phòng gốc).
        if (($number = trim((string) ($data['room_number'] ?? ''))) !== '') {
            $query->where(fn (Builder $where) => $where->where('booking_rooms.room_number', 'like', "%{$number}%")
                ->orWhereIn('booking_rooms.id', BookingRoom::query()->where('room_number', 'like', "%{$number}%")->whereNotNull('move_room')->select('move_room')));
        }
        if (($data['status'] ?? '') !== '') $query->whereIn('status', array_map('intval', explode(',', $data['status'])));
        if ($data['rate_code_id'] ?? null) $query->where('rate_code', $data['rate_code_id']);
        if ($data['room_class_id'] ?? null) $query->where('room_class_id', $data['room_class_id']);
        if ($data['original_room_class_id'] ?? null) $query->whereRaw('CAST(SUBSTRING_INDEX(original_room_class_id, "-", 1) AS UNSIGNED) = ?', [$data['original_room_class_id']]);
        if (($data['stay_status'] ?? '') !== '') {
            $this->applyStayStatus($query, $data);
        } elseif (($data['use_date'] ?? false) && ($data['from_date'] ?? null) && ($data['to_date'] ?? null)) {
            $query->whereDate('arrival_date', '<=', $data['to_date'])->whereDate('departure_date', '>=', $data['from_date']);
        }
    }

    /** Tình trạng lưu trú đã chọn có gồm $category. */
    private function staysInclude(array $data, string $category): bool
    {
        return in_array($category, StayStatusFilter::parse($data['stay_status'] ?? ''), true);
    }

    private function applyStayStatus(Builder $rooms, array $data): void
    {
        $useDate = (bool) ($data['use_date'] ?? false);
        $this->stayStatus->apply($rooms, $data['stay_status'], $useDate ? ($data['from_date'] ?? null) : null, $useDate ? ($data['to_date'] ?? null) : null);
    }

    private function applyBookingSearch(Builder $query, string $search): void
    {
        $search = trim($search);
        if ($search === '') return;
        $query->where(function (Builder $where) use ($search) {
            foreach (['booking_name', 'contact_name', 'contact_phone', 'external_booking_code'] as $column) {
                $where->orWhere($column, 'like', "%{$search}%");
            }
            if (preg_match('/(\d+)$/', $search, $matches)) $where->orWhere('id', (int) $matches[1]);
        });
    }

    /** Apply business filters shared by Booking, Room, and Guest tabs. */
    private function applyBookingFilters(Builder $query, array $data): void
    {
        if ($data['booking_code'] ?? null) {
            $code = trim($data['booking_code']);
            $query->where(function (Builder $where) use ($code) {
                $where->where('external_booking_code', 'like', "%{$code}%");
                // booking_code is an accessor such as GAL1.  The database
                // only stores its numeric id, so remove the hotel prefix.
                $numericId = preg_replace('/[^0-9]/', '', $code);
                if ($numericId !== '') $where->orWhere('id', (int) $numericId);
            });
        }
        foreach ([
            'reference_code' => 'external_booking_code', 'booking_name' => 'booking_name', 'sales_person' => 'sales_person',
        ] as $input => $column) {
            if ($data[$input] ?? null) $query->where($column, 'like', '%'.trim($data[$input]).'%');
        }
        if ($data['contact'] ?? null) {
            $value = trim($data['contact']);
            $query->where(fn (Builder $where) => $where->where('contact_name', 'like', "%{$value}%")->orWhere('contact_phone', 'like', "%{$value}%"));
        }
        foreach (['company_id', 'market_id', 'registration_status_id', 'booker_id', 'customer_source_id', 'created_by_user_id'] as $column) {
            if ($data[$column] ?? null) $query->where($column, $data[$column]);
        }
        if ($data['booking_date'] ?? null) $query->whereDate('booking_date', $data['booking_date']);
    }

    private function applyRoomSearch(Builder $query, string $search): void
    {
        $search = trim($search);
        if ($search === '') return;
        $query->where(function (Builder $where) use ($search) {
            $this->applyLikeSearch($where, $search, ['room_number', 'id']);
            $where->orWhereHas('booking', fn (Builder $booking) => $this->applyBookingSearch($booking, $search));
        });
    }

    private function applyGuestSearch(Builder $query, string $search): void
    {
        $this->applyLikeSearch($query, $search, ['guests.full_name', 'guests.phone', 'guests.email', 'guests.passport_number', 'guests.id_number']);
    }

    private function applyLikeSearch(Builder $query, string $search, array $columns): void
    {
        $search = trim($search);
        if ($search === '') return;
        $query->where(function (Builder $where) use ($search, $columns) {
            foreach ($columns as $column) $where->orWhere($column, 'like', "%{$search}%");
        });
    }

    private function applySort(Builder $query, array $data, array $allowed, string $default): void
    {
        $column = $allowed[$data['sort_by'] ?? ''] ?? $default;
        $direction = $data['sort_dir'] ?? 'desc';
        $query->orderBy($column, $direction);
        // Nhiều booking trùng giá trị sắp xếp: thiếu khóa phụ thì phân trang bị lặp và mất dòng
        if ($column !== 'id') $query->orderBy('id', $direction);
    }

    private function roomMatches(BookingRoom $room, array $data): bool
    {
        if ((int) $room->status === BookingRoom::STATUS_MOVED) return false;
        if ((int) $room->status === BookingRoom::STATUS_CANCELLED && (int) $room->booking?->status !== Booking::STATUS_DELETED
            && !$this->staysInclude($data, 'cancel')) return false;
        if (($data['status'] ?? '') !== '' && !in_array((int) $room->status, array_map('intval', explode(',', $data['status'])), true)) return false;
        if (($data['rate_code_id'] ?? null) && $room->rate_code !== $data['rate_code_id']) return false;
        if (($data['room_class_id'] ?? null) && (int) $room->room_class_id !== (int) $data['room_class_id']) return false;
        if (($data['original_room_class_id'] ?? null) && (int) $room->original_room_class_only_id !== (int) $data['original_room_class_id']) return false;
        if (($data['stay_status'] ?? '') === '' && ($data['use_date'] ?? false) && ($data['from_date'] ?? null) && ($data['to_date'] ?? null)
            && ($room->arrival_date?->toDateString() > $data['to_date'] || $room->departure_date?->toDateString() < $data['from_date'])) return false;

        $search = trim($data['search'] ?? '');
        if ($search === '') return true;
        $booking = $room->booking;
        return collect([$room->id, $room->room_number, $booking?->id, $booking?->booking_code, $booking?->booking_name, $booking?->external_booking_code, $booking?->contact_name, $booking?->contact_phone])
            ->filter(fn ($value) => $value !== null)->contains(fn ($value) => Str::contains(Str::lower((string) $value), Str::lower($search)));
    }
}
