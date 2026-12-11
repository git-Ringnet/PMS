<template>
  <div 
    v-if="show" 
    class="fixed inset-0 bg-black/20 z-[99999] flex items-center justify-center p-4 animate-in"
  >
    <div 
      class="w-full max-w-5xl bg-white shadow-2xl rounded-xl overflow-hidden border border-slate-200 flex flex-col max-h-[90vh]"
      :style="{ transform: `translate(${modalPos.x}px, ${modalPos.y}px)` }"
    >
        
        <!-- HEADER -->
        <div 
          class="flex justify-between items-center px-4 py-2 border-b border-black/10 cursor-move select-none transition-all duration-300 rounded-t-xl"
          :style="{ background: topbarThemeBg }"
          :class="isTopBarThemeDark ? 'text-white' : 'text-slate-900'"
          @mousedown="startDragModal"
        >
            <div class="flex items-center space-x-2">
                <div class="p-1.5 rounded-lg" :class="isTopBarThemeDark ? 'bg-white/10 text-blue-200' : 'bg-black/10 text-slate-800'">
                    <i class="fa-solid fa-file-invoice-dollar text-xs"></i>
                </div>
                <span class="font-bold text-xs tracking-wide">{{ depositForm.id ? 'Sửa Đặt Cọc' : 'Thêm Đặt Cọc' }}</span>
            </div>
            <button @click="close" class="transition p-1.5 rounded-lg cursor-pointer border-none bg-transparent" :class="isTopBarThemeDark ? 'text-slate-300 hover:text-white hover:bg-white/10' : 'text-slate-700 hover:text-black hover:bg-black/10'">
                <i class="fa-solid fa-xmark text-sm"></i>
            </button>
        </div>

        <!-- SCROLLABLE CONTENT -->
        <div class="overflow-y-auto p-4 bg-white flex flex-col space-y-3 shrink-0">
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs text-[#000000D9] font-semibold mb-1">Tên đăng ký</label>
                    <div class="relative">
                        <select disabled class="w-full border border-slate-300 rounded-lg px-3 h-[30px] text-xs font-normal bg-slate-50 text-[#000000D9] appearance-none focus:outline-none shadow-sm cursor-not-allowed">
                            <option>{{ bookingName || 'Chưa có tên' }}</option>
                        </select>
                        <i class="fa-solid fa-chevron-down absolute right-3 top-2.5 text-slate-400 pointer-events-none text-xs"></i>
                    </div>
                </div>
                <div>
                    <label class="block text-xs text-[#000000D9] font-semibold mb-1">Phòng (Đặt cọc riêng cho phòng)</label>
                    <div class="relative">
                        <select 
                          v-model="depositForm.bookingRoomId"
                          @change="handleRoomChange"
                          :disabled="isEditing"
                          :class="[
                            !depositForm.bookingRoomId ? 'text-[#A8B0BF]' : 'text-[#000000D9]',
                            isEditing ? 'opacity-60 cursor-not-allowed bg-slate-100' : 'bg-white',
                            !isEditing && depositForm.bookingRoomId ? 'pr-8' : ''
                          ]"
                          class="w-full border border-slate-300 rounded-lg px-3 h-[30px] text-xs font-normal appearance-none focus:outline-none focus:border-blue-500 shadow-sm cursor-pointer"
                        >
                            <option :value="null" class="text-[#A8B0BF]"></option>
                            <option v-for="r in availableRooms" :key="getBookingRoomId(r)" :value="getBookingRoomId(r)" class="text-[#000000D9]">
                                {{ formatRoomOptionLabel(r) }}
                            </option>
                        </select>
                        <button 
                          v-if="!isEditing && depositForm.bookingRoomId !== null && depositForm.bookingRoomId !== ''" 
                          type="button" 
                          @click.stop="depositForm.bookingRoomId = null; handleRoomChange()" 
                          class="absolute right-7 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                          title="Xóa"
                        >
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                          </svg>
                        </button>
                        <i class="fa-solid fa-chevron-down absolute right-3 top-2.5 text-slate-400 pointer-events-none text-xs"></i>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <div>
                    <label class="block text-xs text-[#000000D9] font-semibold mb-1">Số tiền <span class="text-rose-500">*</span></label>
                    <div class="relative flex items-center">
                        <input 
                          type="text" 
                          inputmode="numeric"
                          :value="depositForm.amount === '' || depositForm.amount === null ? '' : formatCurrencyInput(depositForm.amount)"
                          required
                          @input="handleDepositAmountInput"
                          @keypress="e => { if (!/[0-9]/.test(e.key)) e.preventDefault() }"
                          @focus="e => { if (Number(depositForm.amount || 0) === 0) depositForm.amount = ''; e.target.select() }"
                          @blur="e => { if (depositForm.amount === '' || depositForm.amount === null) depositForm.amount = '' }"
                          :disabled="isEditing"
                          placeholder="0"
                          :class="[
                            { 'opacity-60 cursor-not-allowed !bg-slate-100 !border-slate-300': isEditing },
                            !isEditing && depositForm.amount !== '' && depositForm.amount !== null && Number(depositForm.amount || 0) > 0 ? 'pr-8' : ''
                          ]"
                          class="w-full border border-[#F1DD8A] rounded-lg px-3 h-[30px] text-xs font-normal bg-[#FFF8DB] text-[#000000D9] placeholder-[#A8B0BF] focus:outline-none focus:border-[#eab308] focus:ring-1 focus:ring-[#eab308] shadow-sm"
                        >
                        <button 
                          v-if="!isEditing && depositForm.amount !== '' && depositForm.amount !== null && Number(depositForm.amount || 0) > 0" 
                          type="button" 
                          @click.stop="depositForm.amount = ''" 
                          class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                          title="Xóa"
                        >
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                          </svg>
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-xs text-[#000000D9] font-semibold mb-1">Phương thức đặt cọc <span class="text-rose-500">*</span></label>
                    <div class="relative h-[30px]">
                        <select 
                          v-model="depositForm.paymentMethodId"
                          required
                          @change="handlePaymentMethodChange"
                          :class="[
                            !depositForm.paymentMethodId ? 'text-[#A8B0BF]' : 'text-[#000000D9]',
                            !isEditing && depositForm.paymentMethodId ? 'pr-8' : ''
                          ]"
                          class="w-full border border-[#F1DD8A] rounded-lg px-3 h-full text-xs font-normal bg-[#FFF8DB] appearance-none focus:outline-none focus:border-[#eab308] focus:ring-1 focus:ring-[#eab308] shadow-sm cursor-pointer"
                        >
                            <option :value="null" disabled class="text-[#A8B0BF] font-normal bg-slate-100">Phương thức đặt cọc</option>
                            <option v-for="pm in filteredPaymentMethods" :key="pm.id" :value="pm.code || pm.id" class="text-[#000000D9]">{{ pm.name }}</option>
                        </select>
                        <button 
                          v-if="!isEditing && depositForm.paymentMethodId !== null && depositForm.paymentMethodId !== ''" 
                          type="button" 
                          @click.stop="depositForm.paymentMethodId = null; handlePaymentMethodChange()" 
                          class="absolute right-7 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                          title="Xóa"
                        >
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                          </svg>
                        </button>
                        <i class="fa-solid fa-chevron-down absolute right-3 top-2.5 text-slate-400 pointer-events-none text-xs"></i>
                    </div>
                </div>

                <div>
                    <label class="block text-xs text-[#000000D9] font-semibold mb-1">Tài khoản ngân hàng</label>
                    <div class="relative">
                        <select 
                          v-model="depositForm.bankAccountId"
                          :disabled="isEditing"
                          :class="[
                            !depositForm.bankAccountId ? 'text-[#A8B0BF]' : 'text-[#000000D9]',
                            isEditing ? 'opacity-60 cursor-not-allowed bg-slate-100' : 'bg-white',
                            !isEditing && depositForm.bankAccountId ? 'pr-8' : ''
                          ]"
                          class="w-full border border-slate-300 rounded-lg px-3 h-[30px] text-xs font-normal appearance-none focus:outline-none focus:border-blue-500 shadow-sm cursor-pointer"
                        >
                            <option :value="null" class="text-[#A8B0BF]"></option>
                            <option v-for="account in activeBankAccounts" :key="account.id" :value="account.id" class="text-[#000000D9]">
                              {{ account.code }} - {{ account.bank_account_number }} - {{ account.bank_name }}
                            </option>
                        </select>
                        <button 
                          v-if="!isEditing && depositForm.bankAccountId !== null && depositForm.bankAccountId !== ''" 
                          type="button" 
                          @click.stop="depositForm.bankAccountId = null" 
                          class="absolute right-7 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                          title="Xóa"
                        >
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                          </svg>
                        </button>
                        <i class="fa-solid fa-chevron-down absolute right-3 top-2.5 text-slate-400 pointer-events-none text-xs"></i>
                    </div>
                </div>

                <div>
                    <label class="block text-xs text-[#000000D9] font-semibold mb-1">Ngày <span class="text-rose-500">*</span></label>
                    <SingleDatePicker
                      v-model="depositForm.date"
                      :disabled="isEditing"
                      :min-date="minDepositDate"
                      :start-date="systemDate || depositForm.date"
                      placeholder="dd/mm/yyyy"
                      four-digit-year
                      input-class="!h-[30px] !py-0 !px-3 !rounded-lg !border-[#F1DD8A] !bg-[#FFF8DB] !text-xs !font-normal text-[#000000D9]"
                    />
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs text-[#000000D9] font-semibold mb-1">Mô tả <span class="text-rose-500">*</span></label>
                    <div class="relative">
                      <textarea 
                        v-model="depositForm.note"
                        placeholder="Nhập mô tả..." 
                        class="w-full border border-[#F1DD8A] rounded-lg p-2 pr-8 text-xs font-normal bg-[#FFF8DB] text-[#000000D9] placeholder-[#A8B0BF] focus:outline-none focus:border-[#eab308] focus:ring-1 focus:ring-[#eab308] shadow-sm h-[56px] resize-none"
                      ></textarea>
                      <button 
                        v-if="depositForm.note" 
                        type="button" 
                        @click.stop="depositForm.note = ''" 
                        class="absolute right-2.5 top-2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                        title="Xóa"
                      >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                      </button>
                    </div>
                </div>
                <div>
                    <label class="block text-xs text-[#000000D9] font-semibold mb-1">Lưu hình ảnh (Chứng từ / Biên lai)</label>
                    <div class="border border-dashed border-slate-300 rounded-lg h-[56px] bg-slate-50 flex items-center justify-center hover:bg-slate-100 hover:border-blue-400 transition cursor-pointer relative overflow-hidden group shadow-sm" :class="{ 'cursor-not-allowed opacity-60': isEditing }">
                        <input v-if="!depositForm.image && !isEditing" :key="fileInputKey" type="file" @change="handleDepositImageUpload" class="absolute inset-0 opacity-0 cursor-pointer z-10" accept="image/*">
                        <div class="flex flex-col items-center space-y-1" v-if="!depositForm.image">
                            <i class="fa-solid fa-cloud-arrow-up text-slate-400 group-hover:text-blue-500 transition text-xs"></i>
                            <span class="text-xs text-slate-500 font-normal group-hover:text-blue-600 transition">Nhấp để tải ảnh lên hoặc kéo thả vào đây</span>
                        </div>
                        <div class="flex items-center space-x-2 p-1" v-else>
                            <img :src="getImageUrl(depositForm.image)" class="h-10 w-10 object-cover rounded border cursor-pointer hover:opacity-85 transition z-20" @click.stop="openImage(getImageUrl(depositForm.image))" @error="$event.target.classList.add('hidden')" title="Nhấp để xem ảnh lớn" />
                            <div class="flex flex-col z-20">
                                <span class="text-xs text-green-600 font-bold">Hình ảnh đã chọn</span>
                                <button v-if="!isEditing" type="button" @click.stop="depositForm.image = null; selectedFile = null" class="text-xs text-rose-500 hover:text-rose-700 font-semibold underline mt-0.5 border-none bg-transparent cursor-pointer text-left">
                                    Xóa ảnh
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABLE AND LIST -->
        <div class="bg-slate-50 p-4 border-t border-slate-200 flex-1 flex flex-col overflow-y-auto">
            
            <div class="flex justify-between items-end mb-1.5 shrink-0">
                <h3 class="font-semibold text-[#000000D9] text-xs tracking-wider flex items-center">
                    Danh Sách Đặt Cọc <span v-if="selectedRoomNumber" class="text-blue-600 font-bold ml-1.5 normal-case">(Phòng {{ selectedRoomNumber }})</span> <span class="text-rose-500 ml-1">*</span>
                </h3>
                
                <div class="flex items-center space-x-3">
                    <div class="flex items-center space-x-2">
                        <span class="text-xs text-[#000000D9] font-normal">Hiển thị xoá</span>
                        <button 
                          type="button"
                          @click="showDeleted = !showDeleted"
                          :disabled="isEditing"
                          class="relative inline-flex h-4 w-8 shrink-0 rounded-full border border-transparent transition-colors duration-200 ease-in-out focus:outline-none shadow-inner"
                          :class="[showDeleted ? 'bg-blue-600' : 'bg-slate-300', isEditing ? 'cursor-not-allowed opacity-60' : 'cursor-pointer']"
                        >
                          <span 
                            class="pointer-events-none inline-block h-3 w-3 transform rounded-full bg-white shadow-md ring-0 transition duration-200 ease-in-out"
                            :class="showDeleted ? 'translate-x-4' : 'translate-x-0'"
                          ></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl overflow-x-auto shadow-sm mb-1">
                <table class="w-full border-collapse text-left text-xs">
                    <thead>
                        <tr class="bg-slate-100 text-[#000000D9] font-semibold border-b border-slate-200">
                            <th class="p-2 w-10 text-center align-middle border-r border-slate-200 border">
                                <input 
                                  type="checkbox" 
                                  class="rounded border-slate-300 font-normal"
                                  :checked="selectedDepositIds.length === visibleDeposits?.length && visibleDeposits?.length > 0"
                                  :disabled="isEditing"
                                  @change="selectedDepositIds = $event.target.checked ? visibleDeposits.map(d => d.id) : []"
                                >
                            </th>
                            <th class="p-2 min-w-[80px] text-center align-middle border-r border-slate-200 border">Ngày</th>
                            <th class="p-2 min-w-[60px] text-center align-middle border-r border-slate-200 border">Giờ</th>
                            <th class="p-2 min-w-[130px] text-center align-middle border-r border-slate-200 border">Phương Thức Thanh Toán</th>
                            <th class="p-2 min-w-[150px] text-center align-middle border-r border-slate-200 border">Mô Tả</th>
                            <th class="p-2 min-w-[90px] text-center align-middle border-r border-slate-200 border">Số Tiền</th>
                            <th class="p-2 min-w-[60px] text-center align-middle border-r border-slate-200 border">Tiền Tệ</th>
                            <th class="p-2 min-w-[110px] text-center align-middle border-r border-slate-200 border">Người Nhận</th>
                            <th class="p-2 min-w-[100px] text-center align-middle border-r border-slate-200 border">Chứng Từ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr 
                          v-for="dep in visibleDeposits" 
                          :key="dep.id" 
                          class="border-b border-slate-100 hover:bg-slate-50/80 transition"
                          :class="{ 'bg-blue-50/30': selectedDepositIds.includes(dep.id), 'bg-rose-50/40 text-rose-700': dep.amount < 0 || dep.edit_flag === 1 }"
                        >
                            <td class="p-2 text-center align-middle border-slate-200">
                                <input 
                                  type="checkbox" 
                                  :value="dep.id" 
                                  v-model="selectedDepositIds"
                                  :disabled="isEditing"
                                  class="rounded border-slate-300 font-normal"
                                >
                            </td>
                            <td class="p-2 font-normal text-[#000000D9] align-middle border-slate-200">{{ dep.date }}</td>
                            <td class="p-2 font-normal text-[#000000D9] align-middle border-slate-200">{{ dep.time }}</td>
                            <td class="p-2 font-normal text-[#000000D9] align-middle border-slate-200">{{ paymentMethods.find(x => x.code === dep.paymentMethodId || String(x.id) === String(dep.paymentMethodId))?.name || dep.paymentMethodId || 'BT' }}</td>
                            <td class="p-2 text-[#000000D9] align-middle border-slate-200">
                                <span v-if="dep.roomNumber" class="inline-block bg-blue-50 text-blue-700 text-xs font-semibold px-1.5 py-0.5 rounded border border-blue-200 mr-1.5">
                                    Phòng {{ dep.roomNumber }}
                                </span>
                                <span class="font-normal">{{ dep.note }}</span>
                            </td>
                            <td class="p-2 text-right font-mono font-semibold align-middle border-slate-200" :class="dep.amount < 0 ? 'text-rose-600' : 'text-[#000000D9]'">{{ dep.amount.toLocaleString('en-US') }}</td>
                            <td class="p-2 text-center font-normal text-[#000000D9] align-middle border-slate-200">{{ dep.currency }}</td>
                            <td class="p-2 text-[#000000D9] font-normal align-middle border-slate-200">{{ dep.recipient }}</td>
                            <td class="p-2 text-center align-middle border-slate-200">
                                <div class="flex items-center justify-center space-x-1.5">
                                    <div 
                                      v-for="(img, iIdx) in (dep.images || [])" 
                                      :key="iIdx"
                                      class="relative group w-7 h-7 rounded border border-slate-200 overflow-hidden shadow-sm bg-white cursor-pointer flex-shrink-0"
                                      @click="openImage(getImageUrl(img))"
                                      title="Nhấp để xem chứng từ"
                                    >
                                        <img
                                          v-if="img && img !== 'Chứng từ' && !hasReceiptImageError(dep.id, iIdx)"
                                          :src="getImageUrl(img)"
                                          class="w-full h-full object-cover"
                                          @error="markReceiptImageError(dep.id, iIdx)"
                                        />
                                        <div v-else class="w-full h-full flex items-center justify-center bg-slate-100 text-[10px] font-bold text-slate-500 text-center leading-tight px-0.5">
                                            {{ img && img !== 'Chứng từ' ? 'Không tải được chứng từ' : 'Ảnh' }}
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!visibleDeposits || visibleDeposits.length === 0" class="border-b border-slate-100">
                            <td colspan="9" class="p-4 text-center text-slate-400 italic border-slate-200">Chưa có thông tin đặt cọc.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- FOOTER ACTIONS -->
        <div class="bg-white border-t border-slate-200 p-2.5 px-4 flex justify-between items-center shrink-0 rounded-b-xl">
            
            <div class="flex items-center space-x-2" v-if="!showDeleted && canEditDeposit">
                <button type="button" @click="splitDeposit" :disabled="isSubmitting || isEditing" class="btn-pms-secondary" :class="{ 'opacity-50 cursor-not-allowed': isSubmitting || isEditing }">
                    <i class="fa-solid fa-code-branch text-[11px]"></i>
                    <span>Tách</span>
                </button>
                <button type="button" @click="transferDeposit" :disabled="isSubmitting || isEditing" class="btn-pms-secondary" :class="{ 'opacity-50 cursor-not-allowed': isSubmitting || isEditing }">
                    <i class="fa-solid fa-arrow-right-arrow-left text-[11px]"></i>
                    <span>Chuyển</span>
                </button>
            </div>

            <div class="flex items-center space-x-2 ml-auto">
                <button type="button" v-if="depositForm.id" @click="resetForm(); selectedDepositIds = []" :disabled="isSubmitting" class="btn-pms-close" :class="{ 'opacity-50 cursor-not-allowed': isSubmitting }">
                    <i class="fa-solid fa-arrow-left text-[11px]"></i>
                    <span>Quay lại</span>
                </button>
                <button type="button" data-testid="deposit-print-btn" @click="printDeposits" :disabled="isSubmitting || isEditing" class="btn-pms-secondary" :class="{ 'opacity-50 cursor-not-allowed': isSubmitting || isEditing }">
                    <i class="fa-solid fa-print text-[11px]"></i>
                    <span>In</span>
                </button>
                <button type="button" v-if="canDeleteDeposit" data-testid="deposit-delete-btn" @click="deleteDeposits" :disabled="isSubmitting || isEditing" class="btn-pms-danger" :class="{ 'opacity-50 cursor-not-allowed': isSubmitting || isEditing }">
                    <i class="fa-solid fa-trash-can text-[11px]"></i>
                    <span>Xóa</span>
                </button>
                <button type="button" v-if="canEditDeposit" data-testid="deposit-edit-btn" @click="editDeposit" :disabled="isSubmitting || isEditing" class="btn-pms-primary" :class="{ 'opacity-50 cursor-not-allowed': isSubmitting || isEditing }">
                    <i class="fa-solid fa-pen-to-square text-[11px]"></i>
                    <span>Sửa</span>
                </button>
                <button type="button" v-if="depositForm.id ? canEditDeposit : canCreateDeposit" data-testid="deposit-save-btn" @click="saveDeposit" :disabled="isSubmitting" class="btn-pms-primary" :class="{ 'opacity-50 cursor-not-allowed': isSubmitting }">
                    <i class="fa-regular fa-floppy-disk text-[11px]"></i>
                    <span>Lưu</span>
                </button>
                <button type="button" v-if="!isEditing && canCreateDeposit" data-testid="deposit-add-btn" @click="addDeposit" :disabled="isSubmitting" class="btn-pms-primary" :class="{ 'opacity-50 cursor-not-allowed': isSubmitting }">
                    <i class="fa-solid fa-plus text-[11px]"></i>
                    <span>Thêm</span>
                </button>
            </div>
        </div>

        <!-- CUSTOM SPLIT DEPOSIT MODAL -->
        <div v-if="isSplitOpen" class="fixed inset-0 bg-black/60 z-[100000] flex items-center justify-center p-4 backdrop-blur-xs" style="font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;">
            <div class="w-full max-w-md bg-white rounded-xl shadow-2xl overflow-hidden border border-slate-200 flex flex-col animate-in fade-in duration-200">
                <div 
                  class="flex justify-between items-center px-4 py-2.5 border-b border-black/10 transition-all duration-300 rounded-t-xl"
                  :style="{ background: topbarThemeBg }"
                  :class="isTopBarThemeDark ? 'text-white' : 'text-slate-900'"
                >
                    <div class="flex items-center space-x-2">
                        <i class="fa-solid fa-scissors text-xs" :class="isTopBarThemeDark ? 'text-blue-200' : 'text-slate-800'"></i>
                        <span class="font-bold text-xs uppercase tracking-wide">Tách đặt cọc</span>
                    </div>
                    <button @click="isSplitOpen = false" class="transition cursor-pointer border-none bg-transparent" :class="isTopBarThemeDark ? 'text-slate-300 hover:text-white' : 'text-slate-700 hover:text-black'">
                        <i class="fa-solid fa-xmark text-sm"></i>
                    </button>
                </div>
                <div class="p-5 flex flex-col space-y-4">
                    <div class="flex items-center justify-between gap-4">
                        <span class="text-xs font-bold text-slate-600">Số tiền gốc</span>
                        <div class="relative flex-1 max-w-[240px]">
                            <input 
                              type="text" 
                              readonly 
                              :value="formatCurrencyInput(splitOriginalAmount) + ' VND'"
                              class="w-full border border-slate-200 rounded-lg px-3 h-[32px] text-xs text-right font-bold bg-slate-50 text-slate-400 outline-none cursor-not-allowed"
                            />
                        </div>
                    </div>
                    
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600">Chế độ tách:</span>
                        <div class="flex space-x-2">
                            <button 
                              type="button" 
                              @click="setSplitMode(2)"
                              :class="splitMode === 2 ? 'bg-blue-600 text-white font-bold border-blue-600' : 'bg-slate-100 text-slate-700 hover:bg-slate-200 border-slate-300'"
                              class="px-2.5 py-1 text-[11px] rounded border transition cursor-pointer"
                            >
                              Tách đôi (1/2)
                            </button>
                            <button 
                              type="button" 
                              @click="setSplitMode(3)"
                              :class="splitMode === 3 ? 'bg-blue-600 text-white font-bold border-blue-600' : 'bg-slate-100 text-slate-700 hover:bg-slate-200 border-slate-300'"
                              class="px-2.5 py-1 text-[11px] rounded border transition cursor-pointer"
                            >
                              Tách ba (1/3)
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-4">
                        <span class="text-xs font-bold text-slate-700">Số tiền 1</span>
                        <div class="relative flex-1 max-w-[240px]">
                            <input 
                              type="text" 
                              :value="formatCurrencyInput(splitAmount1)"
                              @input="e => handleSplitAmount1Input(e.target.value)"
                              @focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }"
                              class="w-full border border-slate-300 rounded-lg pl-3 pr-12 h-[32px] text-xs text-right font-bold bg-white text-slate-800 focus:outline-none focus:border-blue-500 shadow-sm"
                            />
                            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400">VND</span>
                        </div>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <span class="text-xs font-bold text-slate-700">Số tiền 2</span>
                        <div class="relative flex-1 max-w-[240px]">
                            <input 
                              type="text" 
                              :value="formatCurrencyInput(splitAmount2)"
                              @input="e => handleSplitAmount2Input(e.target.value)"
                              @focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }"
                              class="w-full border border-slate-300 rounded-lg pl-3 pr-12 h-[32px] text-xs text-right font-bold bg-white text-slate-800 focus:outline-none focus:border-blue-500 shadow-sm"
                            />
                            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400">VND</span>
                        </div>
                    </div>
                    <div v-if="splitMode === 3" class="flex items-center justify-between gap-4">
                        <span class="text-xs font-bold text-slate-700">Số tiền 3</span>
                        <div class="relative flex-1 max-w-[240px]">
                            <input 
                              type="text" 
                              :value="formatCurrencyInput(splitAmount3)"
                              @input="e => handleSplitAmount3Input(e.target.value)"
                              @focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }"
                              class="w-full border border-slate-300 rounded-lg pl-3 pr-12 h-[32px] text-xs text-right font-bold bg-white text-slate-800 focus:outline-none focus:border-blue-500 shadow-sm"
                            />
                            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400">VND</span>
                        </div>
                    </div>
                </div>
                <div class="bg-slate-50 px-5 py-3 border-t border-slate-200 flex justify-end gap-2 rounded-b-xl">
                    <button type="button" @click="isSplitOpen = false" class="px-4 py-1.5 bg-[#e2e8f0] hover:bg-slate-200 text-slate-700 font-bold rounded-lg transition text-xs cursor-pointer border-none">
                        Hủy
                    </button>
                    <button type="button" @click="confirmSplit" class="px-4 py-1.5 bg-[#3b82f6] hover:bg-[#2563eb] text-white font-bold rounded-lg transition text-xs shadow-md flex items-center cursor-pointer border-none">
                        <i class="fa-solid fa-check mr-1.5"></i> Xác nhận
                    </button>
                </div>
            </div>
        </div>

        <!-- CUSTOM TRANSFER DEPOSIT MODAL -->
        <Teleport to="body">
            <div v-if="isTransferOpen" class="fixed inset-0 bg-black/60 z-[2000000] flex items-center justify-center p-4 backdrop-blur-xs select-none" style="font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;">
                <div 
                  class="w-full max-w-lg bg-white rounded-xl shadow-2xl overflow-visible border border-slate-200 flex flex-col relative"
                  :style="{ 
                    transform: `translate3d(${transferModalPos.x}px, ${transferModalPos.y}px, 0px)`,
                    transition: isDraggingTransferModal ? 'none' : 'transform 0.1s ease-out'
                  }"
                >
                    <div 
                      class="flex justify-between items-center px-4 py-2.5 border-b border-black/10 rounded-t-xl cursor-move select-none"
                      :style="{ background: topbarThemeBg }"
                      :class="isTopBarThemeDark ? 'text-white' : 'text-slate-900'"
                      @mousedown="startDragTransferModal"
                      @pointerdown="startDragTransferModal"
                    >
                        <div class="flex items-center space-x-2 pointer-events-none select-none">
                            <i class="fa-solid fa-arrow-right-arrow-left text-xs" :class="isTopBarThemeDark ? 'text-blue-200' : 'text-slate-800'"></i>
                            <span class="font-bold text-xs uppercase tracking-wide">Chuyển đặt cọc</span>
                        </div>
                        <button type="button" @click.stop="isTransferOpen = false" class="transition cursor-pointer border-none bg-transparent" :class="isTopBarThemeDark ? 'text-slate-300 hover:text-white' : 'text-slate-700 hover:text-black'">
                            <i class="fa-solid fa-xmark text-sm"></i>
                        </button>
                    </div>
                    <div class="p-5 flex flex-col space-y-4">
                        <!-- Information summary -->
                        <div class="grid grid-cols-2 gap-4 bg-slate-50 p-3 rounded-lg border border-slate-100 text-xs font-semibold">
                            <div class="flex flex-col space-y-1 border-r border-slate-200 pr-2">
                                <span class="text-[9px] uppercase text-slate-400 font-bold tracking-wider">Bên chuyển cọc</span>
                                <div class="text-slate-800 font-bold truncate">{{ props.bookingName || 'Chưa có tên' }}</div>
                                <div class="text-[10px] text-slate-500 font-semibold">Mã BK: {{ props.bookingCode }}</div>
                            </div>
                            <div class="flex flex-col space-y-1 pl-2">
                                <span class="text-[9px] uppercase text-slate-400 font-bold tracking-wider">Bên nhận cọc</span>
                                <template v-if="transferDestBooking">
                                    <div class="text-green-600 font-bold truncate">{{ destBookingName || transferDestBooking.booking_name || 'Chưa có tên' }}</div>
                                    <div class="text-[10px] text-slate-500 font-semibold">Mã BK: {{ transferDestBooking.booking_code || `GAL${transferDestBooking.id}` }}</div>
                                </template>
                                <template v-else>
                                    <div class="text-slate-400 italic">Vui lòng chọn booking nhận...</div>
                                </template>
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-4">
                            <span class="text-xs font-bold text-slate-700">Số tiền chuyển</span>
                            <div class="relative flex-1 max-w-[280px]">
                                <input 
                                  type="text" 
                                  readonly 
                                  :value="formatCurrencyInput(transferAmount) + ' VND'"
                                  class="w-full border border-slate-200 rounded-lg px-3 h-[32px] text-xs text-right font-bold bg-slate-50 text-slate-600 outline-none cursor-not-allowed"
                                />
                            </div>
                        </div>
                        
                        <div class="flex items-center justify-between gap-4 relative" ref="transferDropdownContainerRef">
                            <span class="text-xs font-bold text-slate-700 shrink-0">Mã booking nhận</span>
                            <div class="relative flex-1 max-w-[320px]">
                                <input 
                                  ref="transferInputRef"
                                  type="text" 
                                  v-model="transferDestSearch"
                                  @focus="openTransferDropdown"
                                  @click="openTransferDropdown"
                                  @input="e => handleSearchBookingInput(e.target.value)"
                                  placeholder="Tìm theo mã hoặc tên khách nhận..."
                                  class="w-full border border-slate-300 rounded-lg pl-3 pr-8 h-[34px] text-xs font-semibold bg-white text-slate-800 focus:outline-none focus:border-blue-500 shadow-sm"
                                />
                                <i 
                                  v-if="transferDestSearch"
                                  @click.stop="clearTransferSelection"
                                  class="fa-solid fa-xmark absolute right-3 top-2.5 text-slate-400 hover:text-rose-500 cursor-pointer text-xs animate-in fade-in"
                                ></i>
                                <i 
                                  v-else
                                  @click.stop="toggleTransferDropdown"
                                  class="fa-solid fa-chevron-down absolute right-3 top-2.5 text-slate-400 text-[10px] cursor-pointer transition-transform duration-200"
                                  :class="{ 'rotate-180 text-blue-500': isDropdownOpen }"
                                ></i>

                                <!-- Dropdown menu: cấu trúc và hiển thị đồng bộ với màn hình hóa đơn chuyển thanh toán (TransferPaymentModal) -->
                                <div 
                                  v-if="isDropdownOpen && filteredDestinationBookings.length > 0" 
                                  :class="openUpwards ? 'bottom-full mb-1.5' : 'top-full mt-1'"
                                  :style="{ maxHeight: dropdownMaxHeight }"
                                  class="absolute left-0 right-0 overflow-y-auto bg-white border border-slate-300 rounded-lg shadow-2xl z-[2000050] py-1 select-none"
                                >
                                    <div 
                                      v-for="booking in filteredDestinationBookings" 
                                      :key="booking.key" 
                                      class="border-b border-gray-100 last:border-b-0"
                                    >
                                        <!-- Dòng Booking: BKK: Mã - Tên -->
                                        <button 
                                          type="button" 
                                          @mousedown.prevent="selectDestination(booking)" 
                                          class="flex w-full items-center gap-3 px-3 py-2 text-left transition-colors hover:bg-sky-50 border-none bg-transparent cursor-pointer"
                                          :class="{ 'bg-blue-50 font-bold': isSelectedDestination(booking) }"
                                        >
                                          <span class="min-w-[36px] font-bold text-gray-900 text-xs">BKK:</span>
                                          <span class="min-w-[75px] font-bold text-gray-900 text-xs">{{ booking.bookingCode }}</span>
                                          <span class="truncate font-bold text-gray-800 text-xs">{{ booking.bookingName }}</span>
                                        </button>
                                        <!-- Dòng phòng con thuộc booking (CHỈ phòng có tình trạng 1 - In-house) -->
                                        <button 
                                          v-for="room in roomsForDestinationBooking(booking)" 
                                          :key="room.key" 
                                          type="button" 
                                          @mousedown.prevent="selectDestination(room)" 
                                          class="flex w-full items-center gap-3 py-1.5 pl-10 pr-3 text-left text-xs text-gray-700 transition-colors hover:bg-sky-50 hover:text-sky-600 border-none bg-transparent cursor-pointer"
                                          :class="{ 'bg-blue-50 font-bold text-blue-600': isSelectedDestination(room) }"
                                        >
                                          <span class="min-w-[50px] font-bold text-gray-800">{{ room.roomNumber }}</span>
                                          <span class="text-gray-400">|</span>
                                          <span class="truncate font-medium text-gray-800">{{ room.guestName }}</span>
                                          <span v-if="room.isPrimary" class="ml-1 text-[9px] text-blue-600 shrink-0">(Khách chính)</span>
                                        </button>
                                    </div>
                                </div>
                                <div 
                                  v-else-if="isDropdownOpen && !isSearchingDest && filteredDestinationBookings.length === 0" 
                                  :class="openUpwards ? 'bottom-full mb-1.5' : 'top-full mt-1'"
                                  class="absolute left-0 right-0 bg-white border border-slate-300 rounded-lg shadow-2xl z-[2000050] p-3 text-center text-xs text-slate-400 italic"
                                >
                                    Không tìm thấy đặt phòng hoặc phòng đang ở phù hợp
                                </div>
                            </div>
                        </div>

                    </div>
                    <div class="bg-slate-50 px-5 py-3 border-t border-slate-200 flex justify-end gap-2 rounded-b-xl">
                        <button type="button" @click="isTransferOpen = false" class="btn-pms-close">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                            <span>Hủy</span>
                        </button>
                        <button type="button" @click="confirmTransfer" class="btn-pms-primary" :disabled="!transferDestBooking">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                              <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/>
                              <polyline points="17 21 17 13 7 13 7 21"/>
                              <polyline points="7 3 7 8 15 8"/>
                            </svg>
                            <span>Xác nhận</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
        <!-- Image Preview Lightbox Modal -->
        <Teleport to="body">
        <div v-if="previewImageUrl" class="fixed inset-0 bg-black/80 z-[2000000] flex items-center justify-center p-4 backdrop-blur-sm animate-in fade-in duration-200" @click="previewImageUrl = null">
            <div class="relative max-w-4xl max-h-[90vh] bg-white rounded-lg p-2 shadow-2xl animate-in zoom-in duration-200 flex flex-col" @click.stop>
                <button @click="previewImageUrl = null" title="Đóng (Esc)" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-rose-600 hover:bg-rose-700 text-white flex items-center justify-center shadow-lg transition cursor-pointer border-none z-50">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </button>
                <div class="overflow-auto max-h-[85vh] flex items-center justify-center rounded">
                    <div v-if="imagePreviewError" class="px-10 py-12 text-center text-sm text-slate-500">
                      Không thể tải ảnh chứng từ.
                    </div>
                    <img v-else :src="previewImageUrl" class="max-w-full max-h-[80vh] object-contain rounded" @error="imagePreviewError = true" />
                </div>
            </div>
        </div>
        </Teleport>
        <!-- Delete reason form required by the payment reversal API -->
        <div v-if="isDeleteReasonOpen" class="fixed inset-0 bg-black/60 z-[2100000] flex items-center justify-center p-4" @click.self="closeDeleteReason">
            <div class="w-full max-w-md bg-white rounded-xl shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-200 flex items-center justify-between rounded-t-xl">
                    <h3 class="text-sm font-bold text-slate-800">Lý do xóa đặt cọc</h3>
                    <button type="button" @click="closeDeleteReason" class="border-none bg-transparent text-slate-500 hover:text-slate-800 cursor-pointer">
                      <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div class="p-4">
                    <div class="mb-3 rounded-lg bg-slate-50 px-3 py-2 text-[11px] text-slate-600">
                      Đã chọn <strong class="text-slate-800">{{ deleteTargetIds.length }}</strong> khoản,
                      tổng <strong class="text-slate-800">{{ formatCurrencyInput(deleteTargetTotal) }} {{ activeCurrency.code || 'VND' }}</strong>
                      trong booking <strong class="text-slate-800">{{ bookingCode || bookingName || 'hiện tại' }}</strong>.
                    </div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">
                      Vui lòng nhập lý do <span class="text-rose-500">*</span>
                    </label>
                    <textarea
                      v-model="deleteReason"
                      maxlength="1000"
                      rows="4"
                      autofocus
                      placeholder="Nhập lý do xóa/đối trừ..."
                      class="w-full border border-slate-300 rounded-lg p-2.5 text-sm text-slate-800 resize-none focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                    ></textarea>
                    <div class="mt-1 text-right text-[10px] text-slate-400">{{ deleteReason.length }}/1000</div>
                </div>
                <div class="px-4 py-3 border-t border-slate-200 bg-slate-50 flex justify-end gap-2 rounded-b-xl">
                    <button type="button" @click="closeDeleteReason" class="px-4 py-1.5 bg-white border border-slate-300 text-slate-700 rounded-lg text-xs font-semibold cursor-pointer">Hủy</button>
                    <button type="button" @click="confirmDelete" :disabled="!deleteReason.trim() || isSubmitting" class="px-4 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-xs font-semibold border-none cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">Xóa đặt cọc</button>
                </div>
            </div>
        </div>
    </div>

    <PrintPreviewModal
      :show="receiptPreview.show"
      title="Phiếu thu"
      :loading="receiptPreview.loading"
      :html="receiptPreview.html"
      z-class="z-[100001]"
      @close="closeReceiptPreview"
    />
  </div>
</template>

<script setup>
import { ref, watch, computed, onUnmounted, nextTick } from 'vue'
import SingleDatePicker from '@/components/SingleDatePicker.vue'
import PrintPreviewModal from '@/pages/frontdesk/components/PrintPreviewModal.vue'
import http from '@/services/http'
import {
  fetchPayments,
  createPayment,
  updatePayment,
  deletePayment,
  splitPayment,
  transferPayment,
  fetchBookings,
  fetchSystemDate,
  fetchHotelSettings
} from '@/services/booking-service'
import { fetchBankAccounts } from '@/services/company-service'
import { useUiStore } from '@/stores/ui-store'
import { useAuthStore } from '@/stores/auth-store'

const props = defineProps({
  show: Boolean,
  bookingId: Number,
  bookingName: String,
  bookingCode: String,
  departmentId: { type: String, default: 'MR' },
  paymentMethods: Array,
  currenciesList: Array,
  deposits: Array,
  rooms: { type: Array, default: () => [] }
})

const emit = defineEmits(['update:show', 'update:deposits', 'update:paymentValue'])

const uiStore = useUiStore()
const authStore = useAuthStore()
// Task 473: quyền riêng cho đặt cọc (thêm / sửa-tách-chuyển / xóa)
const canCreateDeposit = computed(() => authStore.hasPermission('fo.deposit.create'))
const canEditDeposit = computed(() => authStore.hasPermission('fo.deposit.edit'))
const canDeleteDeposit = computed(() => authStore.hasPermission('fo.deposit.delete'))

// Dynamic Theme topbar background sync
const topbarThemeBg = computed(() => {
  return authStore.themeColor || 'var(--pms-custom-theme, #006bdb)'
})

const isTopBarThemeDark = computed(() => {
  const bg = authStore.themeColor
  if (!bg) return true
  if (bg.includes('linear-gradient')) return true
  if (bg.startsWith('#')) {
    const hex = bg.substring(1)
    const rgb = parseInt(hex.length === 3 ? hex.split('').map(c => c + c).join('') : hex, 16)
    if (isNaN(rgb)) return true
    const r = (rgb >> 16) & 0xff
    const g = (rgb >> 8) & 0xff
    const b = (rgb >> 0) & 0xff
    const brightness = (r * 299 + g * 587 + b * 114) / 1000
    return brightness < 185
  }
  return true
})

// ==================== DRAGGABLE MODAL POSITION ====================
const modalPos = ref({ x: 0, y: 0 })
const isDraggingModal = ref(false)
let dragStart = { x: 0, y: 0 }
let rafId = null

function startDragModal(e) {
  const ignoreTags = ['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA', 'A', 'LABEL']
  if (ignoreTags.includes(e.target.tagName) || e.target.closest('button, input, select, textarea, a, label')) return
  
  isDraggingModal.value = true
  dragStart.x = e.clientX - modalPos.value.x
  dragStart.y = e.clientY - modalPos.value.y
  
  document.addEventListener('mousemove', dragModal)
  document.addEventListener('mouseup', stopDragModal)
}

function dragModal(e) {
  if (!isDraggingModal.value) return
  if (rafId) return
  
  rafId = requestAnimationFrame(() => {
    modalPos.value.x = e.clientX - dragStart.x
    modalPos.value.y = e.clientY - dragStart.y
    rafId = null
  })
}

function stopDragModal() {
  isDraggingModal.value = false
  if (rafId) {
    cancelAnimationFrame(rafId)
    rafId = null
  }
  document.removeEventListener('mousemove', dragModal)
  document.removeEventListener('mouseup', stopDragModal)
}

const localDeposits = ref([])
const selectedDepositIds = ref([])
const isSubmitting = ref(false)

// Hiển thị xóa toggle state
const showDeleted = ref(false)
const isDeleteReasonOpen = ref(false)
const deleteReason = ref('')
const deleteTargetIds = ref([])
const deleteTargetTotal = computed(() => localDeposits.value
  .filter(deposit => deleteTargetIds.value.includes(deposit.id))
  .reduce((sum, deposit) => sum + Number(deposit.amount || 0), 0))

// File upload state
const selectedFile = ref(null)
const fileInputKey = ref(0)
const previewImageUrl = ref(null)
const imagePreviewError = ref(false)
const receiptImageErrors = ref({})
const dateInputRef = ref(null)
const bankAccounts = ref([])
const activeBankAccounts = computed(() => (bankAccounts.value || []).filter(account => account.is_active !== false && !account.is_intermediary))

async function loadBankAccounts() {
  try {
    const response = await fetchBankAccounts({ is_intermediary: false, is_active: true })
    bankAccounts.value = response.data?.data || response.data || []
  } catch (error) {
    // Bank selection is optional; an unavailable catalogue must not block
    // adding a cash deposit or opening the existing deposit history.
    bankAccounts.value = []
    console.error('Không thể tải danh sách tài khoản ngân hàng:', error)
  }
}

function openDatePicker() {
  if (depositForm.value?.id) return
  if (dateInputRef.value) {
    if (typeof dateInputRef.value.showPicker === 'function') {
      try {
        dateInputRef.value.showPicker()
      } catch (e) {
        dateInputRef.value.focus()
      }
    } else {
      dateInputRef.value.focus()
    }
  }
}

// System date state
const systemDate = ref(authStore.systemDate || localStorage.getItem('pms_system_date') || new Date().toISOString().split('T')[0])
const oldDayRuleSubjects = ref('')

// Custom Split Modal States
const isSplitOpen = ref(false)
const splitMode = ref(2)
const splitOriginalAmount = ref(0)
const splitAmount1 = ref(0)
const splitAmount2 = ref(0)
const splitAmount3 = ref(0)

function setSplitMode(mode) {
  splitMode.value = mode
  if (mode === 2) {
    splitAmount1.value = Math.floor(splitOriginalAmount.value / 2)
    splitAmount2.value = splitOriginalAmount.value - splitAmount1.value
    splitAmount3.value = 0
  } else if (mode === 3) {
    const part = Math.floor(splitOriginalAmount.value / 3)
    splitAmount1.value = part
    splitAmount2.value = part
    splitAmount3.value = splitOriginalAmount.value - part * 2
  }
}

// Custom Transfer Modal States
const isTransferOpen = ref(false)
const transferAmount = ref(0)
const transferDestRoomId = ref(null)
const transferDestGuestId = ref(null)
const transferDestBooking = ref(null)
const destBookingName = ref('')
const isSearchingDest = ref(false)
const transferDestSearch = ref('')
const searchResults = ref([])
let transferSearchRequestId = 0

const isDropdownOpen = ref(false)
const openUpwards = ref(false)
const dropdownMaxHeight = ref('220px')
const transferDropdownContainerRef = ref(null)
const transferInputRef = ref(null)

function checkDropdownPlacement() {
  nextTick(() => {
    if (!transferInputRef.value) return
    const rect = transferInputRef.value.getBoundingClientRect()
    const spaceBelow = window.innerHeight - rect.bottom
    const spaceAbove = rect.top
    const shouldDropUp = spaceBelow < 250 && spaceAbove > spaceBelow
    openUpwards.value = shouldDropUp
    const availableSpace = shouldDropUp ? Math.max(140, spaceAbove - 30) : Math.max(140, spaceBelow - 30)
    dropdownMaxHeight.value = `${Math.min(260, availableSpace)}px`
  })
}

function openTransferDropdown() {
  isDropdownOpen.value = true
  checkDropdownPlacement()
}

function toggleTransferDropdown() {
  isDropdownOpen.value = !isDropdownOpen.value
  if (isDropdownOpen.value) {
    checkDropdownPlacement()
  }
}

function handleDocumentPointerDown(event) {
  if (!isDropdownOpen.value) return
  if (transferDropdownContainerRef.value && !transferDropdownContainerRef.value.contains(event.target)) {
    isDropdownOpen.value = false
  }
}

// ==================== DRAGGABLE TRANSFER MODAL ====================
const transferModalPos = ref({ x: 0, y: 0 })
const isDraggingTransferModal = ref(false)

function startDragTransferModal(e) {
  const ignoreTags = ['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA', 'A', 'LABEL']
  if (ignoreTags.includes(e.target.tagName) || e.target.closest('button, input, select, textarea, a, label')) return
  
  e.preventDefault()
  isDraggingTransferModal.value = true
  const startX = e.clientX - transferModalPos.value.x
  const startY = e.clientY - transferModalPos.value.y

  function onMove(ev) {
    if (!isDraggingTransferModal.value) return
    ev.preventDefault()
    transferModalPos.value = {
      x: ev.clientX - startX,
      y: ev.clientY - startY
    }
  }

  function onEnd() {
    isDraggingTransferModal.value = false
    window.removeEventListener('mousemove', onMove)
    window.removeEventListener('mouseup', onEnd)
    window.removeEventListener('pointermove', onMove)
    window.removeEventListener('pointerup', onEnd)
    window.removeEventListener('pointercancel', onEnd)
    checkDropdownPlacement()
  }

  window.addEventListener('mousemove', onMove, { passive: false })
  window.addEventListener('mouseup', onEnd)
  window.addEventListener('pointermove', onMove, { passive: false })
  window.addEventListener('pointerup', onEnd)
  window.addEventListener('pointercancel', onEnd)
}

watch(isTransferOpen, (open) => {
  if (open) {
    transferModalPos.value = { x: 0, y: 0 }
    document.addEventListener('pointerdown', handleDocumentPointerDown)
  } else {
    isDropdownOpen.value = false
    document.removeEventListener('pointerdown', handleDocumentPointerDown)
    isDraggingTransferModal.value = false
  }
})

// TC_DP_16 (Modal): nhấn Esc đóng lớp trên cùng — ảnh chứng từ → lý do xóa → tách/chuyển cọc → modal đặt cọc.
function closeTopLayerOnEscape(event) {
  if (event.key !== 'Escape' || event.defaultPrevented) return
  if (receiptPreview.value.show) closeReceiptPreview()
  else if (previewImageUrl.value) previewImageUrl.value = null
  else if (isDeleteReasonOpen.value) closeDeleteReason()
  else if (isSplitOpen.value) isSplitOpen.value = false
  else if (isTransferOpen.value) isTransferOpen.value = false
  else if (props.show) close()
  else return
  event.preventDefault()
}

watch(() => props.show, (open) => {
  if (open) window.addEventListener('keydown', closeTopLayerOnEscape)
  else window.removeEventListener('keydown', closeTopLayerOnEscape)
}, { immediate: true })

onUnmounted(() => {
  window.removeEventListener('keydown', closeTopLayerOnEscape)
  document.removeEventListener('pointerdown', handleDocumentPointerDown)
  document.removeEventListener('mousemove', dragModal)
  document.removeEventListener('mouseup', stopDragModal)
})

// Tham khảo màn hình hóa đơn chuyển thanh toán (CheckoutPage):
// Xây dựng danh sách điểm nhận cọc: gồm Booking (kind: 'booking') và các phòng In-house con (kind: 'room')
const transferDestinations = computed(() => {
  return searchResults.value.flatMap(b => {
    const code = b.booking_code || b.code || `GAL${b.id}`
    const mainGuestName = (
      (b.booking_name && b.booking_name.trim()) ||
      (b.guest_name && b.guest_name.trim()) ||
      (b.contact_name && b.contact_name.trim()) ||
      (b.customer?.full_name && b.customer.full_name.trim()) ||
      (b.customer?.name && b.customer.name.trim()) ||
      (b.company?.name && b.company.name.trim()) ||
      (b.booker?.full_name && b.booker.full_name.trim()) ||
      'Khách lẻ'
    )

    // Tham khảo màn hình hóa đơn chuyển thanh toán:
    // Đối với phòng: CHỈ hiển thị các phòng có tình trạng 1 (In-house / Đang ở),
    // chưa check-out, có số phòng vật lý và không phải phòng ảo.
    const roomDestinations = []
    if (b.booking_rooms && Array.isArray(b.booking_rooms)) {
      b.booking_rooms.forEach(r => {
        const roomNo = String(r.room_number || r.room?.room_number || '').trim()
        const isVirtual = Boolean(b.is_service_only || r.is_virtual || r.is_internal || r.room?.is_virtual || r.room?.is_internal || roomNo.startsWith('0'))
        const isCheckedOut = Number(r.status) === 2 || Boolean(r.checked_out_at)
        const isInHouse = Number(r.status) === 1

        if (isVirtual || isCheckedOut || !isInHouse || !roomNo) return

        const guests = []
        if (r.guests && Array.isArray(r.guests) && r.guests.length > 0) {
          r.guests.forEach(g => {
            if ([3, 100].includes(Number(g.status)) || Number(g.status) === 2) return
            const gName = g.guest?.full_name || g.full_name || (g.first_name ? `${g.first_name} ${g.last_name || ''}`.trim() : '')
            const gId = g.guest_id || g.guest?.id || g.id || null
            if (gName) {
              guests.push({ id: gId, name: gName, isPrimary: Boolean(g.is_primary) })
            }
          })
        }
        if (guests.length === 0 && r.guest_name && r.guest_name.trim()) {
          guests.push({ id: null, name: r.guest_name.trim(), isPrimary: true })
        }
        if (guests.length === 0) {
          guests.push({ id: null, name: mainGuestName, isPrimary: true })
        }
        guests.sort((a, b) => Number(b.isPrimary) - Number(a.isPrimary))

        guests.forEach(g => {
          roomDestinations.push({
            key: `room-${r.id}-guest-${g.id || 'primary'}`,
            bookingId: b.id,
            roomId: r.id,
            guestId: g.id,
            kind: 'room',
            bookingCode: code,
            bookingName: mainGuestName,
            roomNumber: roomNo,
            guestName: g.name,
            isPrimary: g.isPrimary,
            rawBooking: b,
            rawRoom: r,
            label: `Phòng ${roomNo} - ${g.name} (${code})`
          })
        })
      })
    }

    return [
      {
        key: `booking-${b.id}`,
        bookingId: b.id,
        roomId: null,
        guestId: null,
        kind: 'booking',
        bookingCode: code,
        bookingName: mainGuestName,
        rawBooking: b,
        label: `BK ${code} - ${mainGuestName}`
      },
      ...roomDestinations
    ]
  })
})

const filteredDestinationBookings = computed(() => {
  const query = (transferDestSearch.value || '').trim().toLowerCase()
  return transferDestinations.value.filter(item => item.kind === 'booking').filter(booking => !query || (
    booking.label.toLowerCase().includes(query) || transferDestinations.value.some(room => room.kind === 'room' && room.bookingId === booking.bookingId && room.label.toLowerCase().includes(query))
  ))
})

const roomsForDestinationBooking = (booking) => {
  const query = (transferDestSearch.value || '').trim().toLowerCase()
  const bookingMatches = booking.label.toLowerCase().includes(query)
  return transferDestinations.value.filter(room => room.kind === 'room' && room.bookingId === booking.bookingId && (!query || bookingMatches || room.label.toLowerCase().includes(query)))
}

function selectDestination(destination) {
  transferDestBooking.value = destination.rawBooking
  if (destination.kind === 'room') {
    transferDestRoomId.value = destination.roomId
    transferDestGuestId.value = destination.guestId
    transferDestSearch.value = `${destination.roomNumber} | ${destination.guestName} (${destination.bookingCode})`
    destBookingName.value = `Khách nhận: ${destination.guestName} (P.${destination.roomNumber} - ${destination.bookingCode})`
  } else {
    transferDestRoomId.value = null
    transferDestGuestId.value = null
    transferDestSearch.value = `${destination.bookingCode} - ${destination.bookingName}`
    destBookingName.value = `Booking nhận: ${destination.bookingCode} - ${destination.bookingName}`
  }
  isDropdownOpen.value = false
}

function isSelectedDestination(dest) {
  if (!transferDestBooking.value || String(transferDestBooking.value.id) !== String(dest.bookingId)) return false
  if (dest.kind === 'room') {
    return String(transferDestRoomId.value) === String(dest.roomId) && String(transferDestGuestId.value || '') === String(dest.guestId || '')
  }
  return !transferDestRoomId.value
}

const activeCurrency = computed(() => {
  return props.currenciesList?.find(c => c.is_main) || { code: 'VND', decimals_to_round: 0 }
})

// The rule value is a comma-separated list, e.g. admin,FOM,ACC.
const canOperateOldDay = computed(() => {
  const allowed = String(oldDayRuleSubjects.value || '')
    .split(/[,;|]+/)
    .map(value => value.trim().toLowerCase())
    .filter(Boolean)
  const user = authStore.user || {}
  const identifiers = [
    user.username,
    user.job_title_code,
    user.job_title,
    ...(authStore.roles || []).map(role => role.role_code)
  ]
    .filter(Boolean)
    .map(value => String(value).trim().toLowerCase())

  return allowed.some(value => identifiers.includes(value))
})
const isEditing = computed(() => Boolean(depositForm.value.id))
const minDepositDate = computed(() => {
  return canOperateOldDay.value ? null : systemDate.value
})

async function loadOperationalSettings() {
  try {
    const [systemDateResponse, hotelSettingsResponse] = await Promise.all([
      fetchSystemDate(),
      fetchHotelSettings()
    ])
    if (systemDateResponse.data?.data?.system_date) {
      systemDate.value = systemDateResponse.data.data.system_date
      authStore.setSystemDate(systemDate.value)
    }
    oldDayRuleSubjects.value = hotelSettingsResponse.data?.data?.RuleUserCorrectOrPostBillPaymentOldDay || ''
  } catch (err) {
    oldDayRuleSubjects.value = ''
    console.error('Failed to load operational settings:', err)
  }
}
// Dòng 146: HTTT đặt cọc chỉ gồm is_inactive=0, is_free=0 và code <> 'AC' (đồng thời loại nhóm 4, 5)
const filteredPaymentMethods = computed(() => {
  return (props.paymentMethods || []).filter(pm => {
    return pm.payment_group !== 4 && pm.payment_group !== 5 && !pm.is_inactive
      && !pm.is_free && String(pm.code || '').toUpperCase() !== 'AC'
  })
})

function getBookingRoomId(r) {
  if (!r) return null
  if (r.booking_room_id) return r.booking_room_id
  if (r.bookingRoomId) return r.bookingRoomId
  if (r.dbId) return r.dbId
  if (r.roomId) return r.roomId
  if (r.rawRoom && r.rawRoom.id) return r.rawRoom.id
  if (r.rawRoom && r.rawRoom.booking_room_id) return r.rawRoom.booking_room_id
  if (r.id !== undefined && r.id !== null) {
    const sId = String(r.id)
    if (sId.startsWith('R') && sId.length > 1) {
      return sId.substring(1)
    }
    return r.id
  }
  return null
}

// Danh sách các phòng khả dụng để chọn cọc riêng
const availableRooms = computed(() => {
  if (!props.rooms || !Array.isArray(props.rooms)) return []
  return props.rooms
})

function formatRoomOptionLabel(r) {
  const roomNo = r.room_number || r.roomNumber || r.room?.room_number
  const typeName = r.type || r.room_type || r.room_class?.name || r.room_class?.code || r.roomClassCode || ''
  const status = Number(r.bookingRoomStatus !== undefined ? r.bookingRoomStatus : (r.status !== undefined ? r.status : 0))
  let statusTag = ''
  if (status === 100) statusTag = ' (Phòng chuyển)'
  else if (status === 3) statusTag = ' (Đã hủy)'
  else if (status === 2) statusTag = ' (Đã trả)'
  else if (status === 1) statusTag = ' (Đang ở)'
  else if (status === 0) statusTag = ' (Đăng ký)'

  if (roomNo) {
    return `Phòng ${roomNo}${typeName ? ' - ' + typeName : ''}${statusTag}`
  }
  return `[Chưa xếp] ${typeName || ('Phòng ' + (r.id || ''))}${statusTag}`
}

// Lấy số phòng đang chọn (nếu có)
const selectedRoomNumber = computed(() => {
  if (!depositForm.value.bookingRoomId) return null
  const targetRoom = availableRooms.value.find(r => String(getBookingRoomId(r)) === String(depositForm.value.bookingRoomId))
  return targetRoom ? (targetRoom.room_number || targetRoom.roomNumber || targetRoom.room?.room_number || targetRoom.id) : null
})

// Hiển thị danh sách cọc: lọc theo phòng được chọn (nếu chọn phòng cụ thể) và trạng thái hiển thị xóa
const visibleDeposits = computed(() => {
  let list = localDeposits.value.filter(dep => (
    String(dep.pack2 || '').toUpperCase() === 'DPR'
    && String(dep.pack4 || '').toUpperCase() !== 'PY'
  ))
  if (!showDeleted.value) {
    list = list.filter(dep => dep.edit_flag === 0 && dep.status !== 3)
  } else {
    // Task 228: bật "hiển thị xóa" chỉ lấy thêm các dòng xóa (status=3, edit_flag=1), không lấy dòng cọc đã chuyển (status=4)
    list = list.filter(dep => Number(dep.status) !== 4)
  }
  if (depositForm.value.bookingRoomId) {
    list = list.filter(dep => String(dep.bookingRoomId) === String(depositForm.value.bookingRoomId))
  }
  // Keep the original positive line and its negative reversal adjacent.
  return list.sort((a, b) => {
    const aGroup = a.reversal_ref || a.id
    const bGroup = b.reversal_ref || b.id
    if (aGroup !== bGroup) return Number(aGroup) - Number(bGroup)
    return Number(b.amount) - Number(a.amount)
  })
})
const depositForm = ref({
  id: null,
  bookingRoomId: null,
  amount: '',
  paymentMethodId: null,
  bankAccountId: null,
  date: systemDate.value,
  note: '',
  recipient: 'Admin',
  image: null
})

function updateAutoNote() {
  if (depositForm.value.id) return
  const pmId = depositForm.value.paymentMethodId
  const pm = (props.paymentMethods || []).find(x => x.code === pmId || String(x.id) === String(pmId))
  const pmName = pm ? pm.name : ''
  
  let roomTag = ''
  if (depositForm.value.bookingRoomId) {
    const targetRoom = availableRooms.value.find(r => String(getBookingRoomId(r)) === String(depositForm.value.bookingRoomId))
    if (targetRoom) {
      const rNo = targetRoom.room_number || targetRoom.roomNumber || targetRoom.room?.room_number
      if (rNo) roomTag = ` - Phòng ${rNo}`
    }
  }
  depositForm.value.note = `Deposit (${pmName || 'Tiền mặt'})${roomTag}`
}

function handlePaymentMethodChange() {
  const pmId = depositForm.value.paymentMethodId
  const pm = (props.paymentMethods || []).find(x => x.code === pmId || String(x.id) === String(pmId))
  if (!pm) return

  // When editing an existing deposit, changing the payment method must also
  // refresh the description. Amount/date/room remain immutable in the API;
  // the legacy flow always keeps the description aligned with the new method.
  if (depositForm.value.id) {
    let roomTag = ''
    if (depositForm.value.bookingRoomId) {
      const targetRoom = availableRooms.value.find(r => String(getBookingRoomId(r)) === String(depositForm.value.bookingRoomId))
      if (targetRoom) {
        const rNo = targetRoom.room_number || targetRoom.roomNumber || targetRoom.room?.room_number
        if (rNo) roomTag = ` - Phòng ${rNo}`
      }
    }
    depositForm.value.note = `Deposit (${pm.name})${roomTag}`
    return
  }

  updateAutoNote()
}

function handleRoomChange() {
  updateAutoNote()
}

// Auto-fill note based on payment method selection
watch(() => depositForm.value.paymentMethodId, () => {
  // The explicit change handler owns edit-mode updates. This watcher keeps
  // the auto-description behavior for a new deposit without rewriting the
  // existing description while an edit form is being hydrated.
  if (!depositForm.value.id) handlePaymentMethodChange()
})

watch(() => props.show, async (newVal) => {
  if (newVal) {
    modalPos.value = { x: 0, y: 0 }
    await loadOperationalSettings()
    await loadBankAccounts()
    resetForm()
    selectedDepositIds.value = []
    showDeleted.value = false
    closeReceiptPreview()
    receiptImageErrors.value = {}
    isDeleteReasonOpen.value = false
    deleteReason.value = ''
    deleteTargetIds.value = []
    if (props.bookingId) {
      await syncDepositsFromBackend()
    } else {
      localDeposits.value = JSON.parse(JSON.stringify(props.deposits || []))
    }
  }
})

function close() {
  emit('update:show', false)
}

function resetForm() {
  selectedFile.value = null
  fileInputKey.value++
  
  const firstPm = filteredPaymentMethods.value?.[0]
  const defaultPmId = firstPm ? (firstPm.code || firstPm.id) : null
  const defaultPm = firstPm ? (props.paymentMethods || []).find(x => x.code === defaultPmId || String(x.id) === String(defaultPmId)) : null
  const defaultNote = defaultPm ? `Deposit (${defaultPm.name})` : (firstPm ? `Deposit (${firstPm.name})` : '')

  depositForm.value = {
    id: null,
    bookingRoomId: null,
    amount: '',
    paymentMethodId: defaultPmId,
    bankAccountId: null,
    date: systemDate.value,
    note: defaultNote,
    recipient: 'Admin',
    image: null
  }
}

function parseApiDate(dateStr) {
  if (!dateStr) return ''
  if (/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return dateStr
  if (dateStr.includes('T')) {
    const d = new Date(dateStr)
    if (!isNaN(d)) {
      const year = d.getFullYear()
      const month = String(d.getMonth() + 1).padStart(2, '0')
      const day = String(d.getDate()).padStart(2, '0')
      return `${year}-${month}-${day}`
    }
  }
  return dateStr.substring(0, 10)
}

async function syncDepositsFromBackend(dispatchEvents = false) {
  if (!props.bookingId) return
  try {
    const res = await fetchPayments(props.bookingId)
    const paymentsList = res.data?.data || res.data || []
    receiptImageErrors.value = {}
    
    localDeposits.value = paymentsList.map(p => ({
      id: p.id,
      date: p.date ? parseApiDate(p.date).split('-').reverse().join('/') : '',
      time: p.open_time ? p.open_time.substring(0, 5) : '',
      paymentMethodId: p.payment_method_id,
      bookingRoomId: p.booking_room_id || null,
      roomNumber: p.booking_room?.room_number || p.booking_room?.room?.room_number || null,
      note: p.description || '',
      amount: Number(p.amount) || 0,
      currency: p.currency || activeCurrency.value.code || 'VND',
      recipient: p.created_by || 'Admin',
      images: p.image_url || p.image_path ? [p.image_url || p.image_path] : [],
      status: p.status,
      edit_flag: p.edit_flag,
      deleted_at: p.deleted_at || null,
      reversal_ref: p.reversal_ref,
      debit_account: p.debit_account,
      bankAccountId: p.bank_account_id || p.bank_account?.id || null,
      bankAccount: p.bank_account || null,
      departmentId: p.department_id || null,
      outlet: p.outlet || null,
      currencyCode: p.currency || null,
      pack2: p.pack2,
      pack4: p.pack4
    }))

    const activeDeposits = localDeposits.value.filter(p =>
      Number(p.edit_flag ?? 0) === 0
        && !p.deleted_at
        && String(p.pack2 || '').toUpperCase() === 'DPR'
    )
    const totalValue = activeDeposits.reduce((sum, d) => sum + Number(d.amount), 0)

    emit('update:deposits', localDeposits.value)
    emit('update:paymentValue', totalValue)
    if (dispatchEvents) {
      window.dispatchEvent(new CustomEvent('deposit-updated'))
      window.dispatchEvent(new CustomEvent('booking-updated', { detail: { bookingId: props.bookingId } }))
      try {
        if (typeof BroadcastChannel !== 'undefined') {
          const bc = new BroadcastChannel('pms-room-updates')
          bc.postMessage({ type: 'booking-updated', bookingId: props.bookingId, timestamp: Date.now() })
          bc.postMessage('rooms-updated')
          bc.close()
        }
      } catch (e) {
        console.warn('Deposit BroadcastChannel error:', e)
      }
    }
  } catch (err) {
    console.error('Lỗi đồng bộ cọc:', err)
  }
}

function handleDepositImageUpload(event) {
  const file = event.target.files[0]
  if (file) {
    selectedFile.value = file
    depositForm.value.image = URL.createObjectURL(file)
  }
}

function getImageUrl(path) {
  if (!path) return ''
  const rawPath = String(path).replaceAll(String.fromCharCode(92), '/')
  if (/^(blob:|data:|https?:\/\/)/i.test(rawPath)) return rawPath
  const cleanPath = rawPath.replace(/^\/+/, '').replace(/^api\//i, '')
  if (/^(storage|uploads)\//i.test(cleanPath)) return '/' + cleanPath
  // Use the same origin in deployed environments. Vite proxies /storage in
  // development, avoiding a hard-coded localhost host for uploaded receipts.
  return '/storage/' + cleanPath
}

function receiptImageKey(paymentId, imageIndex) {
  return String(paymentId) + ':' + String(imageIndex)
}

function hasReceiptImageError(paymentId, imageIndex) {
  return Boolean(receiptImageErrors.value[receiptImageKey(paymentId, imageIndex)])
}

function markReceiptImageError(paymentId, imageIndex) {
  receiptImageErrors.value = {
    ...receiptImageErrors.value,
    [receiptImageKey(paymentId, imageIndex)]: true,
  }
}

function openImage(url) {
  if (url) {
    imagePreviewError.value = false
    previewImageUrl.value = url
  }
}

async function addDeposit() {
  if (isSubmitting.value) return
  if (!depositForm.value.amount || depositForm.value.amount <= 0) {
    uiStore.showToast('Vui lòng nhập số tiền đặt cọc hợp lệ!', 'warning')
    return
  }
  if (!depositForm.value.paymentMethodId) {
    uiStore.showToast('Vui lòng chọn phương thức đặt cọc!', 'warning')
    return
  }
  if (!depositForm.value.note || !depositForm.value.note.trim()) {
    uiStore.showToast('Vui lòng nhập mô tả!', 'warning')
    return
  }
  if (!depositForm.value.date) {
    uiStore.showToast('Vui lòng chọn ngày đặt cọc!', 'warning')
    return
  }

  // Check rule tạo cọc ngày cũ
  if (depositForm.value.date < systemDate.value && !canOperateOldDay.value) {
    uiStore.showToast('Tài khoản không được phân quyền thêm cọc cho ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay)!', 'warning')
    return
  }

  const confirmed = await uiStore.confirm({
    title: 'Xác nhận thêm đặt cọc',
    message: `Bạn có chắc chắn muốn thêm khoản đặt cọc ${Number(depositForm.value.amount).toLocaleString('en-US')} VND này?`,
    confirmText: 'Đồng ý',
    cancelText: 'Hủy'
  })
  if (!confirmed) return
  
  isSubmitting.value = true
  try {
    if (props.bookingId) {
      const formData = new FormData()
      formData.append('date', depositForm.value.date)
      formData.append('amount', Number(depositForm.value.amount))
      formData.append('payment_method_id', depositForm.value.paymentMethodId)
      if (depositForm.value.bookingRoomId) {
        formData.append('booking_room_id', depositForm.value.bookingRoomId)
      }
      formData.append('description', depositForm.value.note)
      const selectedBank = activeBankAccounts.value.find(account => String(account.id) === String(depositForm.value.bankAccountId))
      if (selectedBank) {
        formData.append('bank_account_id', String(selectedBank.id))
        formData.append('debit_account', selectedBank.accounting_account || '')
      }
      formData.append('currency', activeCurrency.value.code || 'VND')
      formData.append('department_id', props.departmentId || 'MR')
      if (selectedFile.value) {
        formData.append('image', selectedFile.value)
      }
      await createPayment(props.bookingId, formData)
      await syncDepositsFromBackend(true)
      uiStore.showToast('Đã thêm đặt cọc mới thành công!', 'success')
      resetForm()
    } else {
      const now = new Date()
      const timeStr = now.toTimeString().split(' ')[0].substring(0, 5)
      
      let rNo = null
      if (depositForm.value.bookingRoomId) {
        const targetRoom = availableRooms.value.find(r => String(getBookingRoomId(r)) === String(depositForm.value.bookingRoomId))
        if (targetRoom) {
          rNo = targetRoom.room_number || targetRoom.roomNumber || targetRoom.room?.room_number
        }
      }

      const newDep = {
        id: Date.now(),
        date: depositForm.value.date.split('-').reverse().join('/'),
        time: timeStr,
        paymentMethodId: depositForm.value.paymentMethodId,
        bookingRoomId: depositForm.value.bookingRoomId || null,
        roomNumber: rNo,
        note: depositForm.value.note,
        amount: Number(depositForm.value.amount),
        currency: activeCurrency.value.code || 'VND',
        recipient: depositForm.value.recipient || 'Admin',
        images: depositForm.value.image ? [depositForm.value.image] : [],
        status: 1,
        edit_flag: 0,
        reversal_ref: null,
        bankAccountId: depositForm.value.bankAccountId || null,
        debit_account: activeBankAccounts.value.find(account => String(account.id) === String(depositForm.value.bankAccountId))?.accounting_account || null,
        pack2: 'DPR'
      }
      
      localDeposits.value.push(newDep)
      const totalValue = localDeposits.value.reduce((sum, d) => sum + d.amount, 0)
      emit('update:deposits', localDeposits.value)
      emit('update:paymentValue', totalValue)
      
      resetForm()
      uiStore.showToast('Đã thêm đặt cọc mới!', 'success')
    }
  } catch (err) {
    uiStore.showToast(err.response?.data?.message || 'Không thể thêm cọc!', 'error')
  } finally {
    isSubmitting.value = false
  }
}

function editDeposit() {
  if (isEditing.value) return
  if (selectedDepositIds.value.length !== 1) {
    uiStore.showToast('Vui lòng chọn duy nhất 1 cọc để sửa!', 'warning')
    return
  }
  const targetId = selectedDepositIds.value[0]
  const dep = localDeposits.value.find(d => d.id === targetId)
  if (dep) {
    if (dep.edit_flag !== 0 || dep.status === 3) {
      uiStore.showToast('Không thể sửa cọc đã bị xóa!', 'warning')
      return
    }
    let dateVal = dep.date
    if (dateVal.includes('/')) {
      dateVal = dateVal.split('/').reverse().join('-')
    }
    depositForm.value = {
      id: dep.id,
      bookingRoomId: dep.bookingRoomId || null,
      amount: dep.amount,
      paymentMethodId: dep.paymentMethodId,
      bankAccountId: dep.bankAccountId || null,
      date: dateVal,
      note: dep.note,
      recipient: dep.recipient,
      image: dep.images?.[0] || null
    }
  }
}

async function saveDeposit() {
  if (isSubmitting.value) return
  if (!depositForm.value.paymentMethodId) {
    uiStore.showToast('Vui lòng chọn phương thức đặt cọc.', 'warning')
    return
  }
  if (!depositForm.value.date) {
    uiStore.showToast('Vui lòng chọn ngày đặt cọc.', 'warning')
    return
  }
  if (!depositForm.value.id) {
    await addDeposit()
    return
  }
  if (!depositForm.value.note || !depositForm.value.note.trim()) {
    uiStore.showToast('Vui lòng nhập mô tả!', 'warning')
    return
  }

  const confirmed = await uiStore.confirm({
    title: 'Xác nhận cập nhật đặt cọc',
    message: 'Bạn có chắc chắn muốn lưu các thay đổi cho khoản đặt cọc này?',
    confirmText: 'Đồng ý',
    cancelText: 'Hủy'
  })
  if (!confirmed) return
  
  isSubmitting.value = true
  try {
    if (props.bookingId) {
      const formData = new FormData()
      formData.append('_method', 'PUT')
      formData.append('payment_method_id', depositForm.value.paymentMethodId)
      formData.append('description', depositForm.value.note)
      await updatePayment(depositForm.value.id, formData)
      await syncDepositsFromBackend(true)
      uiStore.showToast('Cập nhật đặt cọc thành công!', 'success')
      resetForm()
      selectedDepositIds.value = []
    } else {
      const idx = localDeposits.value.findIndex(d => d.id === depositForm.value.id)
      if (idx !== -1) {
        localDeposits.value[idx].paymentMethodId = depositForm.value.paymentMethodId
        localDeposits.value[idx].note = depositForm.value.note
        localDeposits.value[idx].images = depositForm.value.image ? [depositForm.value.image] : []
        
        const totalValue = localDeposits.value.reduce((sum, d) => sum + d.amount, 0)
        emit('update:deposits', localDeposits.value)
        emit('update:paymentValue', totalValue)
        
        resetForm()
        selectedDepositIds.value = []
        uiStore.showToast('Cập nhật đặt cọc thành công!', 'success')
      }
    }
  } catch (err) {
    uiStore.showToast(err.response?.data?.message || 'Không thể lưu cọc!', 'error')
  } finally {
    isSubmitting.value = false
  }
}

// In phiếu thu các dòng cọc đang chọn theo mẫu Receipt (Cấu hình > Mẫu in).
const receiptPreview = ref({ show: false, loading: false, html: '' })
let receiptRequestId = 0

function closeReceiptPreview() {
  receiptRequestId++
  receiptPreview.value = { show: false, loading: false, html: '' }
}

async function printDeposits() {
  if (isSubmitting.value || isEditing.value) return
  if (selectedDepositIds.value.length === 0) {
    uiStore.showToast('Vui lòng chọn cọc muốn in!', 'warning')
    return
  }
  if (!props.bookingId) {
    uiStore.showToast('Chỉ có thể in cọc của booking đã lưu.', 'warning')
    return
  }
  const requestId = ++receiptRequestId
  receiptPreview.value = { show: true, loading: true, html: '' }
  try {
    const response = await http.post('/print-template-slots/payment-receipt', { payment_ids: selectedDepositIds.value.map(Number) })
    if (requestId !== receiptRequestId) return
    receiptPreview.value = { show: true, loading: false, html: response.data.html }
  } catch (error) {
    if (requestId !== receiptRequestId) return
    closeReceiptPreview()
    const errors = error?.response?.data?.errors
    uiStore.showToast((errors && Object.values(errors).flat()[0]) || error?.response?.data?.message || 'Không thể in phiếu thu.', 'error')
  }
}

async function deleteDeposits() {
  if (isSubmitting.value || isEditing.value) return
  if (selectedDepositIds.value.length === 0) {
    uiStore.showToast('Vui lòng chọn các cọc muốn xóa!', 'warning')
    return
  }

  // Kiểm tra rule xóa cọc ngày cũ
  for (const depId of selectedDepositIds.value) {
    const dep = localDeposits.value.find(d => d.id === depId)
    if (dep) {
      let depDate = dep.date
      if (depDate.includes('/')) {
        depDate = depDate.split('/').reverse().join('-')
      }
      if (depDate < systemDate.value && !canOperateOldDay.value) {
        uiStore.showToast('Bạn không có quyền xóa cọc phát sinh ở ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay)! Chỉ được xóa cọc có ngày = ngày hệ thống.', 'warning')
        return
      }
    }
  }

  if (!props.bookingId) {
    localDeposits.value = localDeposits.value.filter(d => !selectedDepositIds.value.includes(d.id))
    const totalValue = localDeposits.value
      .filter(d => d.edit_flag === 0 && String(d.pack2 || '').toUpperCase() === 'DPR')
      .reduce((sum, d) => sum + Number(d.amount || 0), 0)
    emit('update:deposits', localDeposits.value)
    emit('update:paymentValue', totalValue)
    selectedDepositIds.value = []
    uiStore.showToast('Đã xóa cọc thành công!', 'success')
    return
  }

  const confirmed = await uiStore.confirm({
    title: 'Hủy/Xóa đặt cọc',
    message: 'Bạn có chắc chắn muốn xóa đặt cọc đã chọn?',
    confirmText: 'Tiếp tục',
    cancelText: 'Quay lại'
  })
  if (!confirmed) return

  const authorized = await uiStore.requestAuthorization()
  if (!authorized) return

  deleteTargetIds.value = [...selectedDepositIds.value]
  deleteReason.value = ''
  isDeleteReasonOpen.value = true
}

function closeDeleteReason() {
  if (isSubmitting.value) return
  isDeleteReasonOpen.value = false
  deleteReason.value = ''
  deleteTargetIds.value = []
}

async function confirmDelete() {
  const reason = deleteReason.value.trim()
  if (!reason) {
    uiStore.showToast('Vui lòng nhập lý do xóa đặt cọc!', 'warning')
    return
  }
  if (reason.length > 1000) {
    uiStore.showToast('Lý do xóa không được vượt quá 1000 ký tự!', 'warning')
    return
  }

  isSubmitting.value = true
  try {
    const targetIds = [...deleteTargetIds.value]
    const deletedIds = []
    const failedDeletes = []
    for (const depId of targetIds) {
      try {
        await deletePayment(depId, { reason })
        deletedIds.push(depId)
      } catch (err) {
        failedDeletes.push({ id: depId, error: err })
      }
    }
    await syncDepositsFromBackend(true)
    selectedDepositIds.value = failedDeletes.map(item => item.id)
    if (failedDeletes.length > 0) {
      const firstError = failedDeletes[0].error
      const message = firstError.response?.data?.message || 'Không thể xóa một hoặc nhiều khoản cọc.'
      uiStore.showToast(
        `Đã xóa ${deletedIds.length}/${targetIds.length} khoản cọc. ${message}`,
        'warning'
      )
    } else {
      uiStore.showToast('Đã xóa đặt cọc thành công!', 'success')
    }
    isDeleteReasonOpen.value = false
    deleteReason.value = ''
    deleteTargetIds.value = []
  } catch (err) {
    uiStore.showToast(err.response?.data?.message || 'Lỗi khi xóa cọc!', 'error')
  } finally {
    isSubmitting.value = false
  }
}

function handleSplitAmount1Input(val) {
  const cleaned = cleanCurrencyValue(val)
  splitAmount1.value = Math.min(cleaned, splitOriginalAmount.value)
  if (splitMode.value === 2) {
    splitAmount2.value = Math.max(0, splitOriginalAmount.value - splitAmount1.value)
    splitAmount3.value = 0
  } else {
    const remain = Math.max(0, splitOriginalAmount.value - splitAmount1.value)
    splitAmount2.value = Math.floor(remain / 2)
    splitAmount3.value = remain - splitAmount2.value
  }
}

function handleSplitAmount2Input(val) {
  const cleaned = cleanCurrencyValue(val)
  splitAmount2.value = Math.min(cleaned, splitOriginalAmount.value)
  if (splitMode.value === 2) {
    splitAmount1.value = Math.max(0, splitOriginalAmount.value - splitAmount2.value)
    splitAmount3.value = 0
  } else {
    const remain = Math.max(0, splitOriginalAmount.value - splitAmount2.value)
    splitAmount1.value = Math.floor(remain / 2)
    splitAmount3.value = remain - splitAmount1.value
  }
}

function handleSplitAmount3Input(val) {
  const cleaned = cleanCurrencyValue(val)
  splitAmount3.value = Math.min(cleaned, splitOriginalAmount.value)
  const remain = Math.max(0, splitOriginalAmount.value - splitAmount3.value)
  splitAmount1.value = Math.floor(remain / 2)
  splitAmount2.value = remain - splitAmount1.value
}

async function splitDeposit() {
  if (isEditing.value) return
  if (selectedDepositIds.value.length !== 1) {
    uiStore.showToast('Vui lòng chọn duy nhất 1 cọc để tách!', 'warning')
    return
  }
  const targetId = selectedDepositIds.value[0]
  const dep = localDeposits.value.find(d => d.id === targetId)
  if (!dep) return

  if (dep.edit_flag !== 0 || dep.status === 3) {
    uiStore.showToast('Không thể tách cọc đã bị xóa!', 'warning')
    return
  }

  if (!props.bookingId) {
    uiStore.showToast('Chỉ có thể tách cọc của booking đã lưu.', 'warning')
    return
  }

  splitOriginalAmount.value = dep.amount
  setSplitMode(2)
  isSplitOpen.value = true
}

async function confirmSplit() {
  if (isEditing.value) return
  let amounts = []
  if (splitMode.value === 2) {
    amounts = [splitAmount1.value, splitAmount2.value]
  } else {
    amounts = [splitAmount1.value, splitAmount2.value, splitAmount3.value]
  }

  const total = amounts.reduce((sum, a) => sum + a, 0)
  if (Math.abs(total - splitOriginalAmount.value) > 0.01) {
    uiStore.showToast('Tổng các số tiền tách phải bằng số tiền gốc!', 'warning')
    return
  }
  if (amounts.some(a => a <= 0)) {
    uiStore.showToast('Tất cả số tiền tách phải lớn hơn 0!', 'warning')
    return
  }

  const targetId = selectedDepositIds.value[0]
  try {
    await splitPayment(targetId, { amounts, department_id: props.departmentId || 'MR' })
    await syncDepositsFromBackend(true)
    uiStore.showToast(`Tách cọc thành công (${amounts.length} phần)!`, 'success')
    selectedDepositIds.value = []
    isSplitOpen.value = false
  } catch (err) {
    uiStore.showToast(err.response?.data?.message || 'Không thể tách cọc!', 'error')
  }
}

async function loadAvailableBookingsForTransfer() {
  isSearchingDest.value = true
  const requestId = ++transferSearchRequestId
  try {
    // Tham khảo màn hình hóa đơn chuyển thanh toán (CheckoutPage):
    // Tải tất cả booking có thể chuyển qua: status 0, 1 (stay_only: true, with_billing: true)
    const params = { status: '0,1,4', stay_only: true, with_billing: true }
    const res = await fetchBookings(params)
    const bookings = res.data?.data || res.data || []
    if (requestId !== transferSearchRequestId) return
    searchResults.value = bookings.filter(b => (
      [0, 1].includes(Number(b.status))
      && !b.is_service_only
    ))
  } catch (err) {
    console.error('Lỗi khi tải danh sách booking để chuyển cọc:', err)
    if (requestId === transferSearchRequestId) searchResults.value = []
  } finally {
    if (requestId === transferSearchRequestId) isSearchingDest.value = false
  }
}

function handleSearchBookingInput(query) {
  transferDestSearch.value = query
  isDropdownOpen.value = true
  checkDropdownPlacement()
}

function clearTransferSelection() {
  // Invalidate an in-flight lookup so a late response cannot repopulate a
  // selection the user has just cleared.
  transferSearchRequestId++
  transferDestSearch.value = ''
  transferDestBooking.value = null
  transferDestRoomId.value = null
  transferDestGuestId.value = null
  destBookingName.value = ''
  isDropdownOpen.value = false
}

async function transferDeposit() {
  if (isEditing.value) return
  if (selectedDepositIds.value.length !== 1) {
    uiStore.showToast('Vui lòng chọn duy nhất 1 cọc để chuyển!', 'warning')
    return
  }
  const targetId = selectedDepositIds.value[0]
  const dep = localDeposits.value.find(d => d.id === targetId)
  if (!dep) return

  if (dep.edit_flag !== 0 || dep.status === 3) {
    uiStore.showToast('Không thể chuyển cọc đã bị xóa!', 'warning')
    return
  }

  if (!props.bookingId) {
    uiStore.showToast('Chỉ có thể chuyển cọc của booking đã lưu.', 'warning')
    return
  }

  transferAmount.value = dep.amount
  transferDestSearch.value = ''
  transferDestBooking.value = null
  transferDestRoomId.value = null
  transferDestGuestId.value = null
  destBookingName.value = ''
  searchResults.value = []
  isDropdownOpen.value = false
  isTransferOpen.value = true

  await loadAvailableBookingsForTransfer()
}

async function confirmTransfer() {
  if (isEditing.value) return
  if (!transferDestBooking.value) {
    uiStore.showToast('Vui lòng chọn mã booking nhận!', 'warning')
    return
  }
  const targetId = selectedDepositIds.value[0]
  const payload = {
    target_booking_id: transferDestBooking.value.id,
    department_id: props.departmentId || 'MR',
  }
  if (transferDestRoomId.value) payload.target_room_id = transferDestRoomId.value
  if (transferDestGuestId.value !== null && transferDestGuestId.value !== '') {
    payload.target_guest_id = transferDestGuestId.value
  }
  try {
    await transferPayment(targetId, payload)
    await syncDepositsFromBackend(true)
    uiStore.showToast(`Đã chuyển cọc sang booking ${transferDestBooking.value.booking_code || transferDestBooking.value.code || `GAL${transferDestBooking.value.id}`} thành công!`, 'success')
    selectedDepositIds.value = []
    isTransferOpen.value = false
  } catch (err) {
    uiStore.showToast(err.response?.data?.message || 'Lỗi khi chuyển cọc!', 'error')
  }
}

function handleDepositAmountInput(event) {
  const el = event.target
  const caret = el.selectionStart ?? el.value.length
  const digitsBefore = el.value.slice(0, caret).replace(/[^\d]/g, '').length
  const digits = el.value.replace(/[^0-9]/g, '')
  depositForm.value.amount = digits === '' ? '' : Number(digits)
  const formatted = digits === '' ? '' : formatCurrencyInput(Number(digits))
  el.value = formatted
  let pos = 0
  let seen = 0
  while (pos < formatted.length && seen < digitsBefore) {
    if (/\d/.test(formatted[pos])) seen++
    pos++
  }
  try { el.setSelectionRange(pos, pos) } catch (err) {}
}

function formatCurrencyInput(val) {
  if (val === null || val === undefined || val === '') return '';
  let str = String(val).replace(/[^\d.-]/g, '');
  if (!str) return '';
  
  let parts = str.split('.');
  if (parts.length > 2) parts = [parts[0], parts.slice(1).join('')];
  parts[0] = Number(parts[0]).toLocaleString('en-US');
  return parts.join('.');
}

function cleanCurrencyValue(val) {
  if (val === null || val === undefined || val === '') return 0;
  const cleanStr = String(val).replace(/,/g, '');
  return Number(cleanStr) || 0;
}

function copyToClipboard(text) {
  navigator.clipboard.writeText(text)
  uiStore.showToast('Đã copy ngày đặt cọc!', 'success')
}
</script>
