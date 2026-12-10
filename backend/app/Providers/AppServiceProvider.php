<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
class AppServiceProvider extends ServiceProvider
{
    /** Trường ngữ cảnh luôn lưu kèm khi ghi Lịch sử thao tác cho thao tác sửa (dòng 325). */
    private const ACTIVITY_LOG_CONTEXT_FIELDS = [
        'BookingRoom' => ['booking_id', 'room_number'],
        'Payment' => ['booking_id', 'booking_room_id', 'amount', 'payment_method_id'],
        'BookingRoomService' => ['booking_room_id', 'service_code', 'service_name'],
        'BookingRoomGuest' => ['booking_room_id', 'guest_id'],
        'RoomLock' => ['room_number', 'lock_type'],
        'Room' => ['room_number'],
        'Company' => ['code', 'name'],
        // Sheet GHI LOG dòng 66, 78-93: khi sửa vẫn cần mã / tên để ghi đúng đối tượng
        'Market' => ['id', 'code', 'name'],
        'CustomerSource' => ['id', 'code', 'name'],
        'Branch' => ['id', 'code', 'name'],
        'Booker' => ['id', 'name'],
        'HkStaff' => ['id', 'name'],
        'LostAndFoundItem' => ['id', 'log_no'],
        'Warehouse' => ['id', 'name'],
        'ProductCategory' => ['id', 'name', 'outlet'],
        'Product' => ['id', 'name', 'product_category_id'],
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->register(\Laravel\Reverb\ApplicationManagerServiceProvider::class);
        $this->app->register(\Laravel\Reverb\ReverbServiceProvider::class);
    }

    public function boot(): void
    {
        // Sử dụng PersonalAccessToken model trên mysql_system để token hợp lệ xuyên suốt các chi nhánh
        \Laravel\Sanctum\Sanctum::usePersonalAccessTokenModel(\App\Models\PersonalAccessToken::class);

        if ($this->app->environment('production') || true) {
            URL::forceScheme('https');
        }

        // Đăng ký Broadcaster an toàn (SafePusherBroadcaster) không làm chết request khi WebSocket/Reverb offline
        \Illuminate\Support\Facades\Broadcast::extend('reverb', function ($app, $config) {
            $pusher = $app->make(\Illuminate\Broadcasting\BroadcastManager::class)->pusher($config);
            return new \App\Broadcasting\SafePusherBroadcaster($pusher, $config['jsonp'] ?? false);
        });

        \Illuminate\Support\Facades\Broadcast::extend('pusher', function ($app, $config) {
            $pusher = $app->make(\Illuminate\Broadcasting\BroadcastManager::class)->pusher($config);
            return new \App\Broadcasting\SafePusherBroadcaster($pusher, $config['jsonp'] ?? false);
        });
        // Đăng ký Event Listener toàn cục để tự động bắt các thay đổi dữ liệu của Eloquent
        \Illuminate\Support\Facades\Event::listen('eloquent.*', function ($eventName, array $data) {
            static $dispatchedReservations = [];
            static $dispatchedRooms = [];
            static $roomNumberToIdMap = [];

            if (!str_contains($eventName, 'eloquent.created:') && 
                !str_contains($eventName, 'eloquent.updated:') && 
                !str_contains($eventName, 'eloquent.deleted:')) {
                return;
            }

            $model = $data[0] ?? null;
            if (!$model || !($model instanceof \Illuminate\Database\Eloquent\Model)) {
                return;
            }

            // Bỏ qua ActivityLog và PersonalAccessToken để tránh lặp vô hạn và log rác kỹ thuật
            if ($model instanceof \App\Models\ActivityLog ||
                $model instanceof \App\Models\PersonalAccessToken ||
                $model instanceof \Laravel\Sanctum\PersonalAccessToken) {
                return;
            }

            // Task 325: bản dịch i18n và màu giao diện tự đổi là dữ liệu kỹ thuật, không phải thao tác nghiệp vụ
            if ($model instanceof \App\Models\TranslationEntry ||
                $model instanceof \App\Models\TranslationLocation ||
                $model instanceof \App\Models\TranslationValue ||
                ($model instanceof \App\Models\HotelConfig && str_starts_with((string) ($model->name ?? ''), 'SystemTheme'))) {
                return;
            }

            $action = '';
            if (str_contains($eventName, '.created:')) {
                $action = 'created';
            } elseif (str_contains($eventName, '.updated:')) {
                $action = 'updated';
            } elseif (str_contains($eventName, '.deleted:')) {
                $action = 'deleted';
            }

            $targetId = $model->getKey();
            $targetType = class_basename($model);

            // Phát Broadcast Event Realtime cho các model quan trọng
            try {
                if (in_array($targetType, ['Room', 'RoomLock', 'BookingRoom', 'Booking', 'BookingRoomService', 'ServiceBill', 'Payment', 'BookingRoomGuest', 'Guest'])) {
                    if ($targetType === 'Room') {
                        if (!in_array($targetId, $dispatchedRooms)) {
                            $dispatchedRooms[] = $targetId;
                            event(new \App\Events\RoomStatusUpdated($targetId, $model->status ?? null, "Room {$targetId} updated"));
                        }
                    } elseif ($targetType === 'RoomLock') {
                        $roomNumber = $model->room_number;
                        $roomId = null;
                        if ($roomNumber) {
                            if (isset($roomNumberToIdMap[$roomNumber])) {
                                $roomId = $roomNumberToIdMap[$roomNumber];
                            } else {
                                $room = \App\Models\Room::where('room_number', $roomNumber)->first();
                                $roomId = $room ? $room->id : null;
                                if ($roomId) {
                                    $roomNumberToIdMap[$roomNumber] = $roomId;
                                }
                            }
                        }
                        if ($roomId && !in_array($roomId, $dispatchedRooms)) {
                            $dispatchedRooms[] = $roomId;
                            event(new \App\Events\RoomStatusUpdated($roomId, null, "Room {$model->room_number} lock changed"));
                        }
                    } elseif ($targetType === 'BookingRoom') {
                        $roomNumber = $model->room_number;
                        $roomId = null;
                        if ($roomNumber) {
                            if (isset($roomNumberToIdMap[$roomNumber])) {
                                $roomId = $roomNumberToIdMap[$roomNumber];
                            } else {
                                $room = \App\Models\Room::where('room_number', $roomNumber)->first();
                                $roomId = $room ? $room->id : null;
                                if ($roomId) {
                                    $roomNumberToIdMap[$roomNumber] = $roomId;
                                }
                            }
                        }
                        if ($roomId && !in_array($roomId, $dispatchedRooms)) {
                            $dispatchedRooms[] = $roomId;
                            event(new \App\Events\RoomStatusUpdated($roomId, null, "Booking room changed"));
                        }
                        
                        $bookingId = $model->booking_id;
                        if ($bookingId && !in_array($bookingId, $dispatchedReservations)) {
                            $dispatchedReservations[] = $bookingId;
                            event(new \App\Events\ReservationUpdated($bookingId, $action, "Booking room {$action}"));
                        }
                    } elseif ($targetType === 'Booking') {
                        if (!in_array($targetId, $dispatchedReservations)) {
                            $dispatchedReservations[] = $targetId;
                            event(new \App\Events\ReservationUpdated($targetId, $action, "Booking {$action}"));
                        }
                    } elseif ($targetType === 'BookingRoomService') {
                        $bookingRoom = $model->bookingRoom;
                        if ($bookingRoom && $bookingRoom->booking_id) {
                            $bookingId = $bookingRoom->booking_id;
                            if (!in_array($bookingId, $dispatchedReservations)) {
                                $dispatchedReservations[] = $bookingId;
                                event(new \App\Events\ReservationUpdated($bookingId, 'updated', "Service {$action}"));
                            }
                        }
                    } elseif ($targetType === 'ServiceBill') {
                        // Bill gắn thẳng vào phòng/Master (tách, chuyển, tập hợp bill) không đổi booking_room_services:
                        // vẫn phải báo để màn Hóa đơn ở máy khác tải lại.
                        $bookingId = $model->RegisterID2 ?: $model->RegisterId1;
                        if ($bookingId && !in_array($bookingId, $dispatchedReservations)) {
                            $dispatchedReservations[] = $bookingId;
                            event(new \App\Events\ReservationUpdated($bookingId, $action, "Service bill {$action}"));
                        }
                    } elseif ($targetType === 'Payment') {
                        $bookingId = $model->booking_id;
                        if ($bookingId && !in_array($bookingId, $dispatchedReservations)) {
                            $dispatchedReservations[] = $bookingId;
                            event(new \App\Events\ReservationUpdated($bookingId, $action, "Payment {$action}"));
                        }
                    } elseif ($targetType === 'BookingRoomGuest') {
                        if ($model->booking_room_id) {
                            $bookingRoom = \App\Models\BookingRoom::find($model->booking_room_id);
                            if ($bookingRoom && $bookingRoom->booking_id) {
                                $bookingId = $bookingRoom->booking_id;
                                if (!in_array($bookingId, $dispatchedReservations)) {
                                    $dispatchedReservations[] = $bookingId;
                                    event(new \App\Events\ReservationUpdated($bookingId, $action, "Guest pivot {$action}"));
                                }
                            }
                        }
                    } elseif ($targetType === 'Guest') {
                        $bookingRoomIds = \App\Models\BookingRoomGuest::where('guest_id', $model->id)->pluck('booking_room_id');
                        $bookingIds = \App\Models\BookingRoom::whereIn('id', $bookingRoomIds)->pluck('booking_id')->unique();
                        foreach ($bookingIds as $bId) {
                            if (!in_array($bId, $dispatchedReservations)) {
                                $dispatchedReservations[] = $bId;
                                event(new \App\Events\ReservationUpdated($bId, $action, "Guest info {$action}"));
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("Realtime broadcast error: " . $e->getMessage());
            }

            // Kiểm tra chạy trong console cho Activity Log (CLI không cần ghi Activity Log)
            if (app()->runningInConsole() && !app()->runningUnitTests()) {
                return;
            }

            $request = request();
            if (!$request) {
                return;
            }
            
            // Tìm nhãn đại diện cho Model
            $targetLabel = null;
            if ($model instanceof \App\Models\Booking) {
                $targetLabel = $model->booking_code ?? (\App\Services\ActivityLogService::bookingPrefix() . $model->id);
            } elseif ($model instanceof \App\Models\BookingRoom) {
                // Dòng 325: nhãn phòng thuê luôn kèm mã đăng ký và số phòng (hoặc mã phòng thuê khi chưa gán số)
                $targetLabel = \App\Services\ActivityLogService::bookingPrefix() . $model->booking_id . ' - ' . ($model->room_number ? 'P.' . $model->room_number : $model->id);
            } elseif ($model instanceof \App\Models\Payment) {
                $targetLabel = \App\Services\ActivityLogService::bookingPrefix() . ($model->booking_id ?? '');
            } elseif ($model instanceof \App\Models\HotelConfig) {
                $targetLabel = $model->name ?? $model->config_key ?? $model->description;
            } elseif ($model instanceof \App\Models\Room || $model instanceof \App\Models\RoomLock) {
                $targetLabel = $model->room_number;
            } elseif ($model instanceof \App\Models\BookingRoomService) {
                $targetLabel = $model->service_name ?? $model->description ?? ('Dịch vụ #' . $model->id);
            } elseif ($model instanceof \App\Models\ResidenceDeclaration) {
                $targetLabel = $model->full_name ?? $model->document_number ?? ('Khai báo #' . $model->id);
            } else {
                foreach (['name', 'title', 'code', 'booking_name', 'full_name', 'service_name', 'party_name', 'product_name', 'promo_code', 'config_key', 'username', 'label', 'display_name', 'room_code', 'registration_code', 'item_found', 'log_no', 'month', 'check_code', 'transfer_code', 'warehouse_name', 'document_number'] as $field) {
                    if (isset($model->{$field})) {
                        $targetLabel = $model->{$field};
                        break;
                    }
                }
            }

            $oldValues = null;
            $newValues = null;
            $skipFields = ['updated_at', 'created_at', 'remember_token', 'password'];

            if ($action === 'created') {
                $newValues = [];
                foreach ($model->getAttributes() as $key => $val) {
                    if (in_array($key, $skipFields)) continue;
                    $newValues[$key] = $val;
                }
            } elseif ($action === 'updated') {
                $changes = $model->getChanges();
                $original = $model->getOriginal();
                $oldValues = [];
                $newValues = [];
                foreach ($changes as $key => $newVal) {
                    if (in_array($key, $skipFields)) continue;
                    $oldVal = $original[$key] ?? null;
                    $isDifferent = (is_array($oldVal) || is_array($newVal))
                        ? (json_encode($oldVal) !== json_encode($newVal))
                        : ((string)$oldVal !== (string)$newVal);

                    if ($isDifferent) {
                        $oldValues[$key] = $oldVal;
                        $newValues[$key] = $newVal;
                    }
                }
                if (empty($newValues)) {
                    return;
                }

                // Dòng 325: thao tác sửa chỉ lưu trường thay đổi nên thiếu mã đăng ký / phòng.
                // Giữ kèm các trường ngữ cảnh (giống nhau ở cũ và mới nên không hiện thành dòng thay đổi).
                foreach (self::ACTIVITY_LOG_CONTEXT_FIELDS[$targetType] ?? [] as $contextKey) {
                    if (!array_key_exists($contextKey, $newValues) && array_key_exists($contextKey, $original)) {
                        $oldValues[$contextKey] = $original[$contextKey];
                        $newValues[$contextKey] = $original[$contextKey];
                    }
                }
            } elseif ($action === 'deleted') {
                $oldValues = [];
                foreach ($model->getOriginal() as $key => $val) {
                    if (in_array($key, $skipFields)) continue;
                    $oldValues[$key] = $val;
                }
            }

            $changeData = [
                'target_id' => $targetId,
                'target_type' => $targetType,
                'target_label' => $targetLabel,
                'action' => $action,
                'old_values' => $oldValues,
                'new_values' => $newValues,
            ];

            $modelChanges = $request->attributes->get('_model_changes', []);
            $modelChanges[$targetType] = $changeData;
            $request->attributes->set('_model_changes', $modelChanges);
            $request->attributes->set('_last_model_change', $changeData);
        });
    }
}
