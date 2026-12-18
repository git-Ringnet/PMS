<template>
  <div class="h-full flex flex-col bg-[#dde3ea] p-3 text-xs font-['Roboto',sans-serif]">
    <div class="modal-card flex flex-col h-full bg-white rounded-lg shadow-lg overflow-hidden border border-slate-200 relative">
      <LoadingOverlay :show="loadingProducts || loadingRooms || isSending" />
      
      <!-- INFO STRIP -->
      <div class="info-strip flex items-center gap-3 p-2.5 bg-slate-100 border-b border-slate-200 shrink-0 flex-wrap">
        <div class="info-field flex flex-col gap-1 min-w-[320px] max-w-[450px] relative" ref="dropdownRef">
          <label class="text-xs font-semibold text-[#000000D9]">Phòng / Khách <span class="text-red-500">*</span></label>
          <div 
            @click="canSelectRoom && (isDropdownOpen = !isDropdownOpen)"
            class="flex items-center justify-between rounded-lg px-3 h-8 text-xs shadow-xs transition-colors select-none"
            :class="[
              canSelectRoom ? 'border border-[#F1DD8A] bg-[#FFF8DB] hover:border-amber-500 cursor-pointer' : 'border border-slate-200 bg-[#F8FAFC] cursor-not-allowed text-[#000000D9]'
            ]"
          >
            <div v-if="selectedOption" class="flex items-center gap-1.5 truncate">
              <span class="text-[#000000D9] font-semibold shrink-0">{{ selectedOption.code }}</span>
              <span class="text-slate-300">·</span>
              <span class="text-[#000000D9] shrink-0" :class="selectedOption.isPrimary ? 'font-semibold' : 'font-normal'">{{ selectedOption.roomNumber }}</span>
              <span class="text-slate-300">·</span>
              <span class="text-[#000000D9] truncate" :class="selectedOption.isPrimary ? 'font-semibold' : 'font-normal'">{{ selectedOption.guestName }}</span>
              <span v-if="selectedOption.bookingNoPost || selectedOption.roomNoPost" class="ml-1 shrink-0 rounded bg-rose-100 px-1.5 py-0.5 text-xs font-bold text-rose-700">No Post</span>
            </div>
            <div v-else class="text-slate-400 font-normal italic">
              -- Chọn phòng / khách --
            </div>
            <div class="ml-2 flex shrink-0 items-center gap-1">
              <button v-if="selectedOption && canSelectRoom" type="button" title="Xóa phòng/khách" @click.stop="clearSelectedOption" class="text-slate-400 hover:text-red-500"><X class="h-3.5 w-3.5" /></button>
              <span v-if="canSelectRoom" class="text-xs text-slate-400">▼</span>
            </div>
          </div>

          <!-- Dropdown Menu -->
          <div 
            v-if="isDropdownOpen && canSelectRoom"
            class="absolute left-0 top-full mt-1 w-full min-w-[340px] max-h-[420px] bg-white border border-slate-300 rounded shadow-xl z-50 flex flex-col overflow-hidden"
          >
            <!-- Search inside dropdown -->
            <div class="p-1.5 border-b border-slate-100 bg-slate-50 shrink-0 relative">
              <input 
                type="text" 
                v-model="roomSearchQuery" 
                placeholder="Tìm mã booking, phòng, tên khách..." 
                class="w-full h-7 pl-2.5 pr-7 text-xs border border-slate-300 rounded bg-white focus:outline-none focus:border-blue-500 text-[#000000D9]"
                @click.stop
              />
              <button v-if="roomSearchQuery" type="button" title="Xóa tìm kiếm" @click.stop="roomSearchQuery = ''" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500"><X class="h-3.5 w-3.5" /></button>
            </div>
            
            <!-- Options List Grouped by Booking -->
            <div class="overflow-y-auto flex-1 max-h-[360px]">
              <template v-if="filteredBookingGroups.length > 0">
                <div 
                  v-for="grp in filteredBookingGroups"
                  :key="grp.bookingId ?? `vf-${grp.code}`"
                  class="border-b border-slate-100 last:border-none"
                >
                  <!-- Master Group Header (Non-selectable) -->
                  <div class="px-3 py-1.5 bg-slate-100 text-xs font-semibold text-[#000000D9] sticky top-0 z-10 border-y border-slate-200/80 flex items-center justify-between select-none">
                    <div class="flex items-center gap-1.5 truncate">
                      <span class="font-semibold text-[#000000D9]">{{ grp.code }}</span>
                      <span v-if="grp.bookingName" class="text-[#000000D9] font-semibold">· {{ grp.bookingName }}</span>
                    </div>
                  </div>

                  <!-- Selectable Room Items -->
                  <div 
                    v-for="opt in grp.items" 
                    :key="opt.key"
                    @click="!(opt.bookingNoPost || opt.roomNoPost) && selectOption(opt)"
                    class="flex items-center gap-2 pl-6 pr-3 py-2 text-xs border-b border-slate-50 last:border-none transition-colors select-none"
                    :class="[
                      selectedOption?.key === opt.key ? 'bg-blue-50' : '',
                      (opt.bookingNoPost || opt.roomNoPost) ? 'cursor-not-allowed opacity-50 bg-slate-50' : 'cursor-pointer hover:bg-blue-50/80'
                    ]"
                    :title="(opt.bookingNoPost || opt.roomNoPost) ? (opt.bookingNoPost ? 'Booking đang bật No Post - không thể chọn' : 'Phòng đang bật No Post - không thể chọn') : ''"
                  >
                    <span class="text-[#000000D9] shrink-0" :class="opt.isPrimary ? 'font-semibold' : 'font-normal'">{{ opt.roomNumber }}</span>
                    <span class="text-slate-300">·</span>
                    <span class="text-[#000000D9] truncate" :class="opt.isPrimary ? 'font-semibold' : 'font-normal'">{{ opt.guestName }}</span>
                    <span v-if="opt.bookingNoPost || opt.roomNoPost" class="ml-auto shrink-0 rounded bg-rose-100 px-1.5 py-0.5 text-xs font-bold text-rose-700">No Post</span>
                  </div>
                </div>
              </template>
              <div v-else class="p-3 text-center text-slate-400 text-xs italic">
                Không tìm thấy phòng / khách phù hợp
              </div>
            </div>
          </div>
        </div>

        <div class="info-field flex flex-col gap-1">
          <label class="text-xs font-semibold text-[#000000D9]">Ngày <span class="text-red-500">*</span></label>
          <SingleDatePicker 
            v-model="form.date" 
            :min-date="selectedStayMinDate" 
            :max-date="selectedStayMaxDate" 
            placeholder="dd/mm/yyyy" 
            four-digit-year 
            input-class="input-required h-8 w-[145px]" 
          />
        </div>

        <div class="info-field flex flex-col gap-1">
          <label class="text-xs font-semibold text-[#000000D9]">Tăng giá</label>
          <div class="flex h-8 items-center rounded-lg border border-slate-300 bg-white overflow-hidden shadow-xs" :class="{ 'opacity-40 pointer-events-none': form.isFree }">
            <button type="button" title="Giảm 1%" @click="form.surcharge = Math.max(0, Number(form.surcharge || 0) - 1); onGlobalChange('surcharge')" class="flex w-6 h-full items-center justify-center text-slate-500 hover:bg-slate-100 border-r border-slate-200 cursor-pointer"><Minus class="h-3 w-3" /></button>
            <input 
              type="number" 
              v-model.number="form.surcharge" 
              min="0" 
              max="100" 
              placeholder="0" 
              @input="onGlobalChange('surcharge')"
              class="h-full w-[40px] text-center text-xs text-[#000000D9] bg-white outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
            />
            <button type="button" title="Tăng 1%" @click="form.surcharge = Math.min(100, Number(form.surcharge || 0) + 1); onGlobalChange('surcharge')" class="flex w-6 h-full items-center justify-center text-slate-500 hover:bg-slate-100 border-l border-slate-200 cursor-pointer"><Plus class="h-3 w-3" /></button>
            <span class="h-full px-2 border-l border-slate-200 bg-slate-50 text-xs text-slate-500 flex items-center font-semibold">%</span>
          </div>
        </div>

        <div class="info-field flex flex-col gap-1">
          <label class="text-xs font-semibold text-[#000000D9]">Chiết khấu</label>
          <div class="flex h-8 items-center rounded-lg border border-slate-300 bg-white overflow-hidden shadow-xs" :class="{ 'opacity-40 pointer-events-none': form.isFree }">
            <button type="button" title="Giảm 1%" @click="form.discount = Math.max(0, Number(form.discount || 0) - 1); onGlobalChange('discount')" class="flex w-6 h-full items-center justify-center text-slate-500 hover:bg-slate-100 border-r border-slate-200 cursor-pointer"><Minus class="h-3 w-3" /></button>
            <input 
              type="number" 
              v-model.number="form.discount" 
              min="0" 
              max="100" 
              placeholder="0" 
              @input="onGlobalChange('discount')"
              class="h-full w-[40px] text-center text-xs text-[#000000D9] bg-white outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
            />
            <button type="button" title="Tăng 1%" @click="form.discount = Math.min(100, Number(form.discount || 0) + 1); onGlobalChange('discount')" class="flex w-6 h-full items-center justify-center text-slate-500 hover:bg-slate-100 border-l border-slate-200 cursor-pointer"><Plus class="h-3 w-3" /></button>
            <span class="h-full px-2 border-l border-slate-200 bg-slate-50 text-xs text-slate-500 flex items-center font-semibold">%</span>
          </div>
        </div>

        <div class="info-field flex flex-col gap-1">
          <label class="text-xs font-semibold text-[#000000D9]">&nbsp;</label>
          <label class="mienPhi-wrap flex items-center gap-2 h-8 cursor-pointer select-none text-xs font-semibold text-[#000000D9] hover:text-black" :class="{ 'text-emerald-600 font-bold': form.isFree }">
            <input type="checkbox" v-model="form.isFree" @change="onMienPhiChange" class="w-4 h-4 accent-emerald-600 cursor-pointer" />
            <span>Miễn phí</span>
          </label>
        </div>

        <div class="info-field flex-1 flex flex-col gap-1">
          <label class="text-xs font-semibold text-[#000000D9]">Ghi chú</label>
          <div class="relative">
            <textarea v-model="form.note" class="h-8 w-full rounded border border-slate-300 bg-white py-1 pl-2.5 pr-8 text-xs leading-tight text-[#000000D9] focus:border-blue-500 focus:outline-none resize-none"></textarea>
            <button v-if="form.note" type="button" title="Xóa ghi chú" @click="form.note = ''" class="absolute right-1 top-1/2 -translate-y-1/2 p-1 text-slate-400 hover:text-red-500"><X class="h-3.5 w-3.5" /></button>
          </div>
        </div>
      </div>

      <div v-if="isPostBlocked" class="shrink-0 border-b border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700" role="alert">
        {{ postBlockMessage }}
      </div>

      <!-- MAIN BODY GRID (330px Left | 1fr Right) -->
      <div class="modal-body flex-1 grid grid-cols-1 md:grid-cols-[330px_1fr] overflow-hidden">
        
        <!-- LEFT: PRODUCTS LIST -->
        <div class="col-products border-r border-slate-200 flex flex-col overflow-hidden bg-white">
          <!-- Tab Bar -->
          <div class="tab-bar flex h-10 border-b border-slate-200 bg-slate-100 shrink-0">
            <button 
              v-for="tKey in tabKeys"
              :key="tKey"
              @click="switchTab(tKey)"
              class="tab flex-1 h-10 px-1 text-xs text-center border-none transition-colors cursor-pointer bg-none select-none font-semibold"
              :style="{ color: currentTab === tKey ? '#2563EB' : '#000000D9' }"
            >
              <span class="inline-flex items-center justify-center gap-1.5">
                <img
                  v-if="tabImage(tKey) && !brokenOutletImages[tKey]"
                  :src="tabImage(tKey)"
                  class="w-5 h-5 rounded object-cover shrink-0"
                  :data-testid="'outlet-tab-image-' + tKey"
                  @error="brokenOutletImages[tKey] = true"
                />
                <span>{{ tabLabels[tKey] }}</span>
              </span>
            </button>
          </div>

          <!-- Product Search -->
          <div class="product-search p-2 border-b border-slate-200 shrink-0">
            <div class="search-wrap relative">
              <span class="search-icon absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none">🔍</span>
              <input 
                type="text" 
                v-model="productSearchQuery" 
                placeholder="Tìm sản phẩm..." 
                role="combobox"
                aria-autocomplete="list"
                :aria-expanded="isProductSearchOpen"
                aria-controls="housekeeping-product-suggestions"
                @focus="isProductSearchOpen = true"
                @click="isProductSearchOpen = true"
                @input="onProductSearchInput"
                @blur="closeProductSearch"
                @keydown.esc.stop="closeProductSearch"
                class="w-full h-8 pl-8 pr-8 text-xs border border-slate-300 rounded-lg bg-slate-50 focus:bg-white focus:border-blue-500 text-[#000000D9] outline-none transition-colors"
              />
              <button v-if="productSearchQuery" type="button" title="Xóa tìm kiếm" @click="clearProductSearch" class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500"><X class="h-3.5 w-3.5" /></button>
              <div
                v-if="isProductSearchOpen && productSearchSuggestionGroups.length"
                id="housekeeping-product-suggestions"
                role="listbox"
                class="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-slate-300 bg-white pb-1 shadow-lg"
              >
                <!-- Dòng 551 (note 01/12): gợi ý chia theo nhóm sản phẩm, chọn là thêm luôn vào hóa đơn -->
                <div v-for="group in productSearchSuggestionGroups" :key="group.id" data-testid="hk-product-search-group">
                  <div class="sticky top-0 px-3 py-1.5 text-xs font-bold uppercase tracking-wide text-white" :style="{ background: 'var(--pms-custom-theme, #006bdb)' }" data-testid="hk-product-search-group-title">{{ group.name }}</div>
                  <button
                    v-for="product in group.items"
                    :key="product.id"
                    type="button"
                    role="option"
                    @mousedown.prevent="selectProductSearchSuggestion(product)"
                    class="flex w-full items-center justify-between gap-3 px-3 py-1.5 text-left text-xs text-[#000000D9] hover:bg-blue-50"
                  >
                    <span class="truncate">{{ product.name }}</span>
                    <!-- Dòng 454 (note 28/11): khung tìm kiếm hiện tên và giá sản phẩm, không hiện mã sản phẩm -->
                    <span class="shrink-0 font-semibold text-[#006bdb]">{{ formatCurrency(product.price) }} đ</span>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- Product List -->
          <div class="product-list flex-1 overflow-y-auto">
            <template v-if="filteredProductSubgroups.length > 0">
              <div v-for="sub in filteredProductSubgroups" :key="sub.id">
                <div class="subgroup-header px-3.5 py-1 text-xs font-semibold uppercase tracking-wider text-white border-b border-slate-200 flex items-center gap-1.5" :style="{ background: 'var(--pms-custom-theme, #006bdb)' }">
                  {{ sub.name }}
                </div>
                <template v-if="sub.items && sub.items.length > 0">
                  <div 
                    v-for="p in sub.items" 
                    :key="p.id"
                    @click="addToCart(p)"
                    class="product-item flex items-center gap-2.5 px-3.5 py-2 cursor-pointer border-b border-slate-100 hover:bg-blue-50 transition-colors select-none"
                    :class="{ 'pointer-events-none cursor-not-allowed opacity-45': isPostBlocked }"
                    :aria-disabled="isPostBlocked"
                  >
                    <div class="product-thumb w-8.5 h-8.5 rounded-md bg-slate-50 border border-slate-200 flex items-center justify-center text-base shrink-0 overflow-hidden">
                      <img v-if="p.image && !brokenImages[p.id]" :src="p.image" class="w-full h-full object-cover" @error="brokenImages[p.id] = true" />
                      <span v-else>{{ p.icon || '📦' }}</span>
                    </div>
                    <div class="product-info flex-1 min-w-0">
                      <div class="product-name text-xs text-[#000000D9] font-normal leading-tight truncate">{{ p.name }}</div>
                      <div class="product-price text-xs text-[#006bdb] font-semibold mt-0.5">{{ formatCurrency(p.price) }} đ</div>
                    </div>
                    <button 
                      @click.stop="addToCart(p)"
                      :disabled="isPostBlocked"
                      class="product-add w-6 h-6 rounded-full text-white border-none cursor-pointer flex items-center justify-center shrink-0 transition-opacity hover:opacity-90 leading-none disabled:cursor-not-allowed disabled:opacity-40"
                      :style="{ background: 'var(--pms-custom-theme, #006bdb)' }"
                      title="Thêm"
                    >
                      <Plus class="h-3.5 w-3.5" />
                    </button>
                  </div>
                </template>
                <div v-else class="px-3.5 py-2 text-xs text-slate-400 italic border-b border-slate-100 bg-slate-50/50">
                  Chưa có sản phẩm trong nhóm này
                </div>
              </div>
            </template>
            <div v-else class="tbl-empty flex flex-col items-center justify-center p-8 text-slate-400 text-xs gap-2 text-center">
              <span class="text-3xl opacity-30">🔍</span>
              <span>Không tìm thấy sản phẩm</span>
            </div>
          </div>
        </div>

        <!-- RIGHT: SELECTED SERVICES TABLE -->
        <div class="col-right flex flex-col overflow-hidden bg-white">
          <!-- Table Header -->
          <div class="tbl-head grid bg-slate-100 border-b-2 border-slate-200 px-3 h-10 items-center gap-1.5 shrink-0 grid-cols-[36px_minmax(140px,1.2fr)_100px_90px_100px_110px_115px_44px]">
            <div class="th font-semibold text-xs text-[#000000D9] text-center">STT</div>
            <div class="th font-semibold text-xs text-[#000000D9] text-center">Sản Phẩm</div>
            <div class="th font-semibold text-xs text-[#000000D9] text-center">Giá</div>
            <div class="th font-semibold text-xs text-[#000000D9] text-center">SL</div>
            
            <!-- Toggle Discount / Surcharge Mode -->
            <div class="th-toggle-wrap relative flex flex-col items-center">
              <div 
                @click="toggleDiscountMode"
                class="th-toggle flex flex-col items-center justify-center cursor-pointer select-none p-0.5 rounded hover:bg-slate-200 transition-colors"
                :class="{ 'text-amber-600': discountMode === 'pt', 'pointer-events-none opacity-40': form.isFree }"
              >
                <span class="th-main text-xs font-semibold" :class="discountMode === 'pt' ? 'text-amber-600' : 'text-[#000000D9]'">
                  {{ discountMode === 'pt' ? '% Phụ Thu' : '% Giảm' }}
                </span>
                <span class="th-hint text-xs text-slate-400 whitespace-nowrap scale-90" :class="{ 'text-amber-600/70': discountMode === 'pt' }">
                  ↔ click đổi
                </span>
              </div>
            </div>

            <div class="th font-semibold text-xs text-[#000000D9] text-center">
              {{ discountMode === 'pt' ? 'Tiền Phụ Thu' : 'Tiền Giảm' }}
            </div>
            <div class="th font-semibold text-xs text-[#000000D9] text-center">Thành Tiền</div>
            <div class="th font-semibold text-xs text-[#000000D9] text-center"></div>
          </div>

          <!-- Table Body -->
          <div class="tbl-body flex-1 overflow-y-auto">
            <template v-if="cart.length > 0">
              <template v-for="grpKey in tabKeys" :key="grpKey">
                <template v-if="groupedCart[grpKey] && groupedCart[grpKey].length > 0">
                  <!-- Group Header -->
                  <div class="group-header px-2 py-1 text-xs font-semibold uppercase tracking-wider text-[#000000D9] bg-slate-100 border-b border-slate-200 flex items-center gap-1.5">
                    <span class="group-dot w-2 h-2 rounded-full" :style="{ background: GROUP_COLORS[grpKey] || '#64748b' }"></span>
                    <span class="text-[#000000D9] font-semibold">{{ GROUP_LABELS[grpKey] }}</span>
                  </div>

                  <!-- Group Rows -->
                  <div 
                    v-for="(item, idx) in groupedCart[grpKey]" 
                    :key="item.product.id"
                    class="tbl-row grid px-3 gap-1.5 items-center min-h-[44px] border-b border-slate-200 hover:bg-slate-50 transition-colors text-xs grid-cols-[36px_minmax(140px,1.2fr)_100px_90px_100px_110px_115px_44px]"
                  >
                    <div class="cell-stt text-center text-[#000000D9] font-normal">{{ getItemIndex(grpKey, idx) }}</div>
                    <div class="cell-name text-[#000000D9] font-normal truncate pl-2" :title="item.product.name">{{ item.product.name }}</div>
                    <div class="cell-price text-center text-[#000000D9] font-normal tabular-nums">
                      <input
                        v-if="item.product.flexible_price"
                        type="text"
                        inputmode="decimal"
                        :value="flexiblePriceInputs[item.product.id] ?? formatPriceInput(item.unitPrice)"
                        @input="updateFlexiblePrice(item, $event.target.value)"
                        @blur="formatFlexiblePriceInput(item)"
                        class="h-7 w-full rounded-lg border border-slate-300 bg-white px-2 text-center text-xs text-[#000000D9] outline-none focus:border-blue-500"
                        :aria-label="`Giá bán ${item.product.name}`"
                      />
                      <span v-else>{{ formatCurrency(item.unitPrice) }}</span>
                    </div>
                    
                    <!-- Qty Stepper -->
                    <div class="flex h-7 overflow-hidden rounded-lg border border-slate-300 bg-white shadow-xs">
                      <button type="button" title="Giảm số lượng" @click="item.qty = Math.max(1, Number(item.qty || 1) - 1); refreshCart()" class="flex w-5 items-center justify-center text-slate-500 hover:bg-slate-100 cursor-pointer"><Minus class="h-3 w-3" /></button>
                      <input type="number" v-model.number="item.qty" min="1" @input="refreshCart" class="min-w-0 flex-1 border-x border-slate-200 text-center text-xs text-[#000000D9] outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none" />
                      <button type="button" title="Tăng số lượng" @click="item.qty = Number(item.qty || 0) + 1; refreshCart()" class="flex w-5 items-center justify-center text-slate-500 hover:bg-slate-100 cursor-pointer"><Plus class="h-3 w-3" /></button>
                    </div>

                    <!-- Pct Stepper -->
                    <div class="flex h-7 overflow-hidden rounded-lg border border-slate-300 bg-white shadow-xs" :class="{ 'opacity-40 pointer-events-none bg-slate-100': form.isFree }">
                      <button type="button" title="Giảm 1%" @click="item.discPct = Math.max(0, Number(item.discPct || 0) - 1); refreshCart()" class="flex w-5 items-center justify-center text-slate-500 hover:bg-slate-100 cursor-pointer"><Minus class="h-3 w-3" /></button>
                      <!-- Dòng 545: tick Miễn phí thì % giảm hiện 100% (bill post giảm 100%); bỏ tick trở lại % đã nhập -->
                      <input 
                        type="number" 
                        :value="form.isFree ? 100 : item.discPct" 
                        min="0" 
                        max="100" 
                        :disabled="form.isFree"
                        :placeholder="globalPct ? `${globalPct}` : '0'"
                        @input="item.discPct = $event.target.value === '' ? '' : Number($event.target.value); refreshCart()"
                        class="min-w-0 flex-1 border-x border-slate-200 text-center text-xs text-[#000000D9] outline-none disabled:bg-slate-100 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                      />
                      <button type="button" title="Tăng 1%" @click="item.discPct = Math.min(100, Number(item.discPct || 0) + 1); refreshCart()" class="flex w-5 items-center justify-center text-slate-500 hover:bg-slate-100 cursor-pointer"><Plus class="h-3 w-3" /></button>
                    </div>

                    <!-- Discount / Surcharge Value -->
                    <div 
                      class="cell-discount-val text-center text-xs tabular-nums"
                      :class="{ 
                        'text-rose-600 font-semibold': discountMode === 'gg' && calcRow(item).discAmt > 0,
                        'text-amber-600 font-semibold': discountMode === 'pt' && calcRow(item).discAmt > 0,
                        'text-slate-400': calcRow(item).discAmt <= 0
                      }"
                    >
                      {{ calcRow(item).discAmt > 0 ? formatCurrency(calcRow(item).discAmt) : '—' }}
                    </div>

                    <!-- Line Total -->
                    <div class="cell-total text-center font-semibold text-[#000000D9] text-xs tabular-nums">
                      {{ formatCurrency(calcRow(item).net) }}
                    </div>

                    <!-- Delete Button -->
                    <div class="cell-del flex justify-center">
                      <button 
                        @click="removeFromCart(item.product.id)"
                        class="w-7 h-7 rounded text-rose-500 hover:text-rose-700 hover:bg-rose-100 flex items-center justify-center transition-colors cursor-pointer border-none bg-transparent"
                        title="Xóa món"
                      >
                        <Trash2 class="h-5 w-5" />
                      </button>
                    </div>
                  </div>
                </template>
              </template>

              <!-- Total Sum Row -->
              <div class="tbl-total-row flex justify-end items-center gap-2 p-2.5 px-3 border-t-2 border-slate-300 bg-slate-100">
                <span class="tbl-total-lbl text-xs font-semibold text-[#000000D9]">Thành Tiền</span>
                <span class="tbl-total-val text-xs font-bold text-[#155DFC] min-w-[90px] text-right">{{ formatCurrency(grandTotal) }}</span>
              </div>
            </template>

            <!-- Empty Cart State -->
            <div v-else class="tbl-empty flex flex-col items-center justify-center min-h-[220px] h-full text-slate-400 text-xs p-10 text-center gap-2">
              <div class="text-4xl opacity-30 leading-none mb-1">🛒</div>
              <div class="text-xs text-slate-500 font-medium leading-normal">Chọn sản phẩm từ danh sách bên trái để thêm</div>
            </div>
          </div>
        </div>

      </div>

      <!-- FOOTER -->
      <div class="modal-footer border-t-2 border-slate-200 bg-slate-100 flex items-center justify-end p-2.5 shrink-0 gap-2">
        <div class="footer-actions flex gap-2">
          <button @click="undoCart" class="btn-pms-danger h-8 px-4 text-xs flex items-center gap-1.5 cursor-pointer">
            <RotateCcw class="h-3.5 w-3.5" />
            <span>Undo</span>
          </button>
          <button v-feature="'hk.service.post_bill'" @click="sendToRoom" :disabled="isSending || isPostBlocked" class="btn-pms-primary h-8 px-4 text-xs flex items-center gap-1.5 disabled:cursor-not-allowed disabled:opacity-50">
            <span v-if="isSending" class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
            <Save v-else class="h-3.5 w-3.5" />
            <span>Gửi về phòng</span>
          </button>
        </div>
      </div>

    </div>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, watch } from 'vue'
import { Minus, Plus, Trash2, X, Save, RotateCcw } from '@lucide/vue'
import { useUiStore } from '@/stores/ui-store'
import { usePermission } from '@/composables/usePermission'
import { fetchBookings, fetchSystemDate } from '@/services/booking-service'
import http from '@/services/http'
import { notifyBookingsUpdated } from '@/utils/booking-update-broadcast'
import { fetchHousekeepingOutlets } from '@/services/housekeeping-outlet-service'
import { productDisplayImage, outletImage } from '@/utils/hk-product-image'
import { groupProductSuggestions, postableRoomGuests } from '@/utils/hk-product-search'
// Import LoadingOverlay component của hệ thống
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import SingleDatePicker from '@/components/SingleDatePicker.vue'

// Ảnh sản phẩm lỗi (không tải được) thì hiện biểu tượng thay thế
const brokenImages = ref({})

const props = defineProps({
  initialRoomId: {
    type: [String, Number],
    default: ''
  },
  includeInitialCheckedOutRoom: {
    type: Boolean,
    default: false
  },
  initialGuestId: {
    type: [String, Number],
    default: ''
  },
  isModal: {
    type: Boolean,
    default: false
  },
  department: {
    type: String,
    default: 'HK'
  },
  postingSource: {
    type: String,
    default: 'HK'
  },
  initialAdjustment: {
    type: Object,
    default: null
  },
  initialFolioId: {
    type: [String, Number],
    default: 1
  }
})

const emit = defineEmits(['close', 'success'])

const uiStore = useUiStore()
const { can, canAny } = usePermission()
const canPostHousekeepingBill = computed(() => canAny(['hk.service.bill', 'fo.service.add', 'fo.service.edit']))

const isNoPostEnabled = value => value === true || value === 1 || ['1', 'true', 'yes'].includes(String(value ?? '').trim().toLowerCase())

const bookingGroups = ref([])
const roomGuestOptions = ref([])
const selectedOption = ref(null)
// Modal mở từ phòng cụ thể (Lễ tân/Sơ đồ phòng) thì khóa phòng; modal "Thêm bill" ở Tìm kiếm hóa đơn HK không truyền phòng nên phải cho chọn.
const canSelectRoom = computed(() => !props.isModal || !props.initialRoomId)
const isPostBlocked = computed(() => Boolean(selectedOption.value?.bookingNoPost || selectedOption.value?.roomNoPost))
const postBlockMessage = computed(() => selectedOption.value?.bookingNoPost
  ? 'Booking đang bật No Post — không thể thêm hoặc gửi dịch vụ.'
  : 'Phòng đang bật No Post — không thể thêm hoặc gửi dịch vụ.')
const isDropdownOpen = ref(false)
const roomSearchQuery = ref('')
const dropdownRef = ref(null)
const loadingRooms = ref(true)

const form = ref({
  roomId: '',
  guestId: '',
  date: new Date().toISOString().split('T')[0],
  folio: Number(props.initialFolioId) || 1,
  surcharge: 0,
  discount: 0,
  isFree: false,
  note: ''
})
const systemDate = ref(form.value.date)

const handleClickOutside = (e) => {
  if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
    isDropdownOpen.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
  loadSystemDate()
  loadBookingRooms()
  loadDbProducts()
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
})

const filteredBookingGroups = computed(() => {
  const q = roomSearchQuery.value.trim().toLowerCase()
  if (!q) return bookingGroups.value

  const result = []
  bookingGroups.value.forEach(group => {
    const codeMatch = group.code.toLowerCase().includes(q)
    const nameMatch = (group.bookingName || '').toLowerCase().includes(q)

    const matchedItems = group.items.filter(opt =>
      codeMatch ||
      nameMatch ||
      opt.roomNumber.toLowerCase().includes(q) ||
      opt.guestName.toLowerCase().includes(q) ||
      opt.label.toLowerCase().includes(q)
    )

    if (matchedItems.length > 0) {
      result.push({
        ...group,
        items: matchedItems
      })
    }
  })

  return result
})

const formatDateDisplay = (isoStr) => {
  if (!isoStr) return ''
  const parts = String(isoStr).slice(0, 10).split('-')
  if (parts.length === 3) return `${parts[2]}/${parts[1]}/${parts[0]}`
  return isoStr
}

const selectOption = (opt) => {
  selectedOption.value = opt
  if (opt) {
    form.value.roomId = opt.bookingRoomId
    form.value.guestId = opt.guestId
    // Mặc định giữ ngày hệ thống (luôn được post); chỉ dời lên ngày đến khi phòng chưa tới.
    if (opt.arrivalDate && form.value.date < opt.arrivalDate) {
      form.value.date = opt.arrivalDate
    }
  } else {
    form.value.roomId = ''
    form.value.guestId = ''
  }
  isDropdownOpen.value = false
}

const clearSelectedOption = () => {
  selectOption(null)
  roomSearchQuery.value = ''
  isDropdownOpen.value = true
}

const parseLocalDateYMD = (dateVal) => {
  if (!dateVal) return ''
  if (typeof dateVal === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(dateVal)) return dateVal
  const d = new Date(dateVal)
  if (isNaN(d.getTime())) return String(dateVal).slice(0, 10)
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

const selectedStayMinDate = computed(() => selectedOption.value?.arrivalDate || null)
const selectedStayMaxDate = computed(() => {
  if (selectedOption.value?.departureDate) {
    return selectedOption.value.departureDate
  }
  return systemDate.value || null
})

const syncSelectedOption = () => {
  if (!roomGuestOptions.value.length) return
  const rId = form.value.roomId || props.initialRoomId
  const gId = form.value.guestId || props.initialGuestId

  let matched = null
  if (gId) {
    matched = roomGuestOptions.value.find(o => 
      (String(o.bookingRoomId) === String(rId) || String(o.roomId) === String(rId) || String(o.bookingId) === String(rId)) &&
      String(o.guestId) === String(gId)
    )
  }
  if (!matched && rId) {
    matched = roomGuestOptions.value.find(o => 
      String(o.bookingRoomId) === String(rId) || String(o.roomId) === String(rId) || String(o.bookingId) === String(rId)
    )
  }

  if (matched) {
    selectOption(matched)
  } else if (!rId && !gId) {
    selectOption(null)
  }
}

const loadSystemDate = async () => {
  try {
    const res = await fetchSystemDate()
    const sysDate = res.data?.data?.system_date || res.data?.system_date
    if (sysDate) {
      systemDate.value = sysDate
      form.value.date = sysDate
    }
  } catch (err) {
    console.error('Lỗi khi tải ngày hệ thống:', err)
  }
}

const loadBookingRooms = async () => {
  loadingRooms.value = true
  try {
    // Từ menu HK chỉ hiển thị khách/phòng đang Inhouse; khi mở từ Room Map
    // vẫn giữ được phòng Reservation được truyền vào để đối chiếu đúng luồng legacy.
    const fromRoomMap = Boolean(props.initialRoomId)
    const includeCheckedOutTarget = Boolean(props.includeInitialCheckedOutRoom && props.initialRoomId)
    const statusFilter = includeCheckedOutTarget ? '0,1,2' : (fromRoomMap ? '0,1' : '1')
    const res = await fetchBookings({ status: statusFilter, stay_only: true })
    const list = [...(res.data?.data || res.data || [])]
    // Note 27/11: phòng ảo (folio không có booking) vẫn cho phép tạo bill buồng phòng khi mở từ màn Hóa đơn/Sơ đồ phòng.
    if (fromRoomMap) {
      try {
        const virtualRes = await http.get('/virtual-room-folios')
        list.push(...(virtualRes.data?.data || []))
      } catch (err) {
        console.error('Không tải được folio phòng ảo:', err)
      }
    }
    const allOptions = []
    const groups = []

    list.forEach(b => {
      const code = b.booking_code || b.code || ''
      const mainGuestName = (
        (b.guest_name && b.guest_name.trim()) ||
        (b.booking_name && b.booking_name.trim()) ||
        (b.contact_name && b.contact_name.trim()) ||
        (b.customer?.full_name && b.customer.full_name.trim()) ||
        (b.customer?.name && b.customer.name.trim()) ||
        (b.booker?.full_name && b.booker.full_name.trim()) ||
        (b.booker?.name && b.booker.name.trim()) ||
        (b.company?.name && b.company.name.trim()) ||
        'Khách lẻ'
      )

      if (b.booking_rooms && b.booking_rooms.length > 0) {
        const activeRooms = b.booking_rooms.filter(r => {
          const roomStatus = Number(r.status)
          const isInitialCheckedOutRoom = includeCheckedOutTarget
            && roomStatus === 2
            && String(r.id ?? '') === String(props.initialRoomId)

          if (isInitialCheckedOutRoom) return true
          return fromRoomMap ? roomStatus === 1 || roomStatus === 0 : roomStatus === 1
        })
        if (activeRooms.length > 0) {
          const groupItems = []
          activeRooms.forEach(r => {
            const rawRoomNo = r.room_number || r.room || (r.room && r.room.room_number) || ''
            const roomNoDisplay = String(rawRoomNo).toLowerCase().startsWith('phòng') ? rawRoomNo : `Phòng ${rawRoomNo}`
            
            const roomGuests = postableRoomGuests(r.guests, {
              includeCheckedOut: Number(r.status) === 2,
              keepGuestId: String(r.id ?? '') === String(props.initialRoomId) ? props.initialGuestId : null,
            }).map(g => ({
              id: g.guest_id || g.guest?.id || g.id,
              name: g.guest?.full_name || g.full_name || (g.first_name ? `${g.first_name} ${g.last_name || ''}`.trim() : ''),
              isPrimary: Boolean(g.is_primary)
            })).filter(g => g.id && g.name)

            if (roomGuests.length > 0) {
              roomGuests.forEach(g => {
                const opt = {
                  key: `${r.id}_${g.id}`,
                  bookingRoomId: r.id || b.id,
                  roomId: r.room_id || r.id,
                  guestId: g.id,
                  bookingId: b.id,
                  code: code,
                  roomNumber: roomNoDisplay,
                  guestName: g.name,
                  isPrimary: g.isPrimary,
                  bookingNoPost: isNoPostEnabled(b.no_post),
                  roomNoPost: isNoPostEnabled(r.no_post),
                  arrivalDate: parseLocalDateYMD(r.arrival_date || b.arrival_date),
                  departureDate: parseLocalDateYMD(r.departure_date || b.departure_date),
                  label: `${code} · ${roomNoDisplay} · ${g.name}`
                }
                allOptions.push(opt)
                groupItems.push(opt)
              })
            } else {
              let fallbackGuest = r.guest_name && r.guest_name.trim() ? r.guest_name.trim() : mainGuestName
              const opt = {
                key: `${r.id}_default`,
                bookingRoomId: r.id || b.id,
                roomId: r.room_id || r.id,
                guestId: '',
                bookingId: b.id,
                code: code,
                roomNumber: roomNoDisplay,
                guestName: fallbackGuest,
                isPrimary: true,
                bookingNoPost: isNoPostEnabled(b.no_post),
                roomNoPost: isNoPostEnabled(r.no_post),
                arrivalDate: parseLocalDateYMD(r.arrival_date || b.arrival_date),
                departureDate: parseLocalDateYMD(r.departure_date || b.departure_date),
                label: `${code} · ${roomNoDisplay} · ${fallbackGuest}`
              }
              allOptions.push(opt)
              groupItems.push(opt)
            }
          })

          if (groupItems.length > 0) {
            groups.push({
              bookingId: b.id,
              code: code,
              bookingName: b.booking_name || mainGuestName,
              items: groupItems
            })
          }
        }
      }
    })

    roomGuestOptions.value = allOptions
    bookingGroups.value = groups
    syncSelectedOption()
  } catch (err) {
    console.error('Lỗi khi tải dữ liệu booking cho dropdown:', err)
    roomGuestOptions.value = []
    bookingGroups.value = []
  } finally {
    loadingRooms.value = false
  }
}

watch(() => [props.initialRoomId, props.initialGuestId], () => {
  syncSelectedOption()
})

const dbProductsData = ref({})
const housekeepingOutlets = ref([])

const loadingProducts = ref(true)

const loadDbProducts = async () => {
  loadingProducts.value = true
  if (typeof brokenImages !== 'undefined') brokenImages.value = {}
  if (typeof brokenOutletImages !== 'undefined') Object.keys(brokenOutletImages).forEach(key => delete brokenOutletImages[key])
  try {
    const [resCats, resProds, resOutlets] = await Promise.all([
      http.get('/product-categories'),
      http.get('/products'),
      fetchHousekeepingOutlets()
    ])

    housekeepingOutlets.value = (resOutlets.data || []).filter(o => o.is_active && o.show_in_add_service && o.service_code)
    if (!tabKeys.value.includes(currentTab.value)) currentTab.value = housekeepingOutlets.value[0]?.code || ''

    const categories = Array.isArray(resCats.data) ? resCats.data : (resCats.data?.data || [])
    const products = Array.isArray(resProds.data) ? resProds.data : (resProds.data?.data || [])

    const newDbData = Object.fromEntries(housekeepingOutlets.value.map(o => [o.code, []]))

    categories
      .slice()
      .sort((a, b) => Number(a.id) - Number(b.id))
      .forEach(cat => {
        const configured = housekeepingOutlets.value.find(o =>
          String(o.code).toLowerCase() === String(cat.outlet || '').toLowerCase() ||
          String(o.name).toLowerCase() === String(cat.outlet || cat.name || '').toLowerCase() ||
          String(o.code).toLowerCase() === String(cat.outlet || '').toLowerCase()
        )
        const tabKey = configured?.code
        if (!tabKey) return
        if (!newDbData[tabKey]) newDbData[tabKey] = []
        const category = {
          id: Number(cat.id),
          name: cat.name,
          items: []
        }

        const catProducts = (cat.products && cat.products.length > 0)
          ? cat.products
          : products.filter(p => p.product_category_id === cat.id)

        catProducts.forEach(p => {
          if (Number(p.open_key) !== 1) return
          if (p.is_active === 0 || p.is_active === false) return
          let svcPercent = Number(p.service_charge_percent) || 0
          let taxPercent = Number(p.tax_percent) || 0
          let spcTaxPercent = Number(p.special_tax_percent) || 0

          category.items.push({
          id: p.id,
          name: p.name,
          // Product.price is the configured selling price, inclusive of taxes/fees.
          price: Number(p.price) || 0,
          // Dòng 354: không gắn cứng localhost, dùng đường dẫn /storage/... chạy được trên server.
          // Dòng 534: sản phẩm chưa có ảnh riêng dùng ảnh outlet (giống màn Tạo menu).
          image: productDisplayImage(p, configured),
          icon: productDisplayImage(p, configured) ? null : '📦',
          product_code: p.product_code,
          service_charge_percent: svcPercent,
          special_tax_percent: spcTaxPercent,
          tax_percent: taxPercent
          ,product_category_id: p.product_category_id
          ,product_group_id: p.product_group_id
          ,flexible_price: Boolean(p.flexible_price)
          })

          productGroup[p.id] = tabKey
        })

        // Preserve legacy configuration order: category ID first, then product ID.
        category.items.sort((a, b) => Number(a.id) - Number(b.id))
        newDbData[tabKey].push(category)
      })

    dbProductsData.value = newDbData
  } catch (err) {
    console.error('Lỗi khi tải danh mục/sản phẩm PMS từ CSDL:', err)
  } finally {
    loadingProducts.value = false
  }
}

onMounted(() => {
  loadSystemDate()
  loadBookingRooms()
  loadDbProducts()
})

const tabLabels = computed(() => Object.fromEntries(housekeepingOutlets.value.map(o => [o.code, o.name])))
const GROUP_LABELS = tabLabels
const GROUP_COLORS = { MB: '#2563eb', LA: '#16a34a', BR: '#d97706', AM: '#7c3aed' }

const currentTab = ref('')
// Dòng 534: ảnh outlet hiện cạnh tên outlet trên thanh tab
const brokenOutletImages = reactive({})
function tabImage(tabKey) {
  return outletImage(housekeepingOutlets.value.find(o => o.code === tabKey))
}
const tabKeys = computed(() => housekeepingOutlets.value.map(o => o.code))
const productSearchQuery = ref('')
const productSearchSelectedId = ref(null)
const isProductSearchOpen = ref(false)
const flexiblePriceInputs = ref({})
const discountMode = ref('gg') // 'gg' = Giảm giá | 'pt' = Phụ thu
const globalPct = ref(0)
const cart = ref([])
const isSending = ref(false)

const productGroup = {}

const adjustmentGroup = (serviceCode) => {
  const prefix = String(serviceCode || '').toUpperCase().split('_')[0]
  const outlet = housekeepingOutlets.value.find(item =>
    String(item.code).toUpperCase() === prefix || String(item.service_code || '').toUpperCase() === prefix
  )
  return outlet?.code || housekeepingOutlets.value[0]?.code || ''
}

const loadInitialAdjustment = () => {
  const adjustment = props.initialAdjustment
  if (!adjustment?.items?.length) return

  form.value.date = String(adjustment.serviceDate || form.value.date).slice(0, 10)
  form.value.folio = Number(adjustment.folio) || 1
  form.value.note = adjustment.note || form.value.note
  form.value.isFree = Boolean(adjustment.isFree)
  cart.value = adjustment.items.map((item, index) => {
    const productId = `adjustment-${item.id || index}`
    const product = {
      id: productId,
      name: item.serviceName || item.description || 'Dịch vụ buồng phòng',
      price: Number(item.amount) || (Number(item.totalAmount) / (Number(item.quantity) || 1)) || 0,
      unit: item.unit || 'Cái',
      product_code: item.serviceCode || ''
    }
    productGroup[productId] = adjustmentGroup(item.serviceCode)
    return { product, unitPrice: product.price, qty: Number(item.quantity) || 1, discPct: 0 }
  })
  currentTab.value = adjustmentGroup(adjustment.items[0]?.serviceCode)
}

watch(() => props.initialAdjustment, loadInitialAdjustment, { immediate: true, deep: true })

const switchTab = (tabKey) => {
  currentTab.value = tabKey
  clearProductSearch()
}

const filteredProductSubgroups = computed(() => {
  const currentDbTab = dbProductsData.value[currentTab.value] || []
  const q = productSearchQuery.value.trim().toLowerCase()
  const selectedId = productSearchSelectedId.value

  return currentDbTab.map(category => ({
    id: category.id,
    name: category.name,
    items: (category.items || []).filter(product => {
      const productName = String(product.name || '').toLowerCase()
      const productCode = String(product.product_code || '').toLowerCase()
      return (!selectedId || product.id === selectedId) && (!q || productName.includes(q) || productCode.includes(q))
    })
  }))
})

const productSearchSuggestionGroups = computed(() => groupProductSuggestions(filteredProductSubgroups.value))

const onProductSearchInput = () => {
  productSearchSelectedId.value = null
  isProductSearchOpen.value = true
}

const clearProductSearch = () => {
  productSearchQuery.value = ''
  productSearchSelectedId.value = null
  isProductSearchOpen.value = false
}

const closeProductSearch = () => {
  isProductSearchOpen.value = false
}

// Dòng 551 (note 01/12 + 02/12): chọn sản phẩm là thêm vào hóa đơn luôn; giữ nguyên từ khóa và danh sách
// đang mở (ô tìm vẫn giữ focus) để chọn tiếp sản phẩm khác mà không phải bấm ra ngoài rồi bấm lại.
const selectProductSearchSuggestion = (product) => {
  addToCart(product)
  isProductSearchOpen.value = true
}

const onGlobalChange = (source) => {
  if (source === 'surcharge' && (form.value.surcharge || 0) > 0) {
    form.value.discount = 0
  } else if (source === 'discount' && (form.value.discount || 0) > 0) {
    form.value.surcharge = 0
  }

  const surcharge = Number(form.value.surcharge) || 0
  const discount = Number(form.value.discount) || 0
  const prevMode = discountMode.value

  if (surcharge > 0) {
    discountMode.value = 'pt'
  } else {
    discountMode.value = 'gg'
  }

  if (prevMode !== discountMode.value) {
    cart.value.forEach(item => { item.discPct = 0 })
  }

  globalPct.value = discountMode.value === 'gg' ? discount : surcharge
}

const onMienPhiChange = () => {
  if (form.value.isFree) {
    form.value.surcharge = 0
    form.value.discount = 0
    globalPct.value = 0
    discountMode.value = 'gg'
    cart.value.forEach(item => { item.discPct = 0 })
  }
}

const toggleDiscountMode = () => {
  if (form.value.isFree) return
  discountMode.value = discountMode.value === 'gg' ? 'pt' : 'gg'
  form.value.surcharge = 0
  form.value.discount = 0
  globalPct.value = 0
  cart.value.forEach(item => { item.discPct = 0 })
}

const addToCart = (product) => {
  if (isPostBlocked.value) {
    uiStore.showToast(postBlockMessage.value, 'warning')
    return
  }
  const existing = cart.value.find(c => c.product.id === product.id)
  if (existing) {
    existing.qty++
  } else {
    const unitPrice = Number(product.price) || 0
    cart.value.push({ product: { ...product }, unitPrice, qty: 1, discPct: 0 })
    if (product.flexible_price) {
      flexiblePriceInputs.value[product.id] = formatPriceInput(unitPrice)
    }
  }
}

const removeFromCart = (id) => {
  cart.value = cart.value.filter(c => c.product.id !== id)
  delete flexiblePriceInputs.value[id]
}

const undoCart = () => {
  cart.value = []
  flexiblePriceInputs.value = {}
}

const calcRow = (item) => {
  const base = Number(item.unitPrice ?? item.product.price) * (item.qty || 1)
  if (form.value.isFree) {
    return { base, discAmt: base, net: 0 }
  }
  const itemPct = Number(item.discPct) || 0
  const totalPct = Math.min(100, Math.max(0, globalPct.value + itemPct))
  const discAmt = Math.round((base * totalPct) / 100)
  const net = discountMode.value === 'gg' ? base - discAmt : base + discAmt
  return { base, discAmt, net }
}

const groupedCart = computed(() => {
  const map = Object.fromEntries(tabKeys.value.map(key => [key, []]))
  cart.value.forEach(item => {
    const grp = productGroup[item.product.id] || currentTab.value
    if (!map[grp]) map[grp] = []
    map[grp].push(item)
  })
  return map
})

const getItemIndex = (grpKey, idx) => {
  let count = 0
  const keys = tabKeys.value
  for (const k of keys) {
    if (k === grpKey) {
      return count + idx + 1
    }
    count += (groupedCart.value[k] || []).length
  }
  return idx + 1
}

const grandTotal = computed(() => {
  return cart.value.reduce((sum, item) => sum + calcRow(item).net, 0)
})

const refreshCart = () => {
  // Triggers re-computation
}

const parsePriceInput = (value) => {
  const normalized = String(value ?? '').replace(/,/g, '').replace(/[^\d.]/g, '')
  const [whole = '', ...fractionParts] = normalized.split('.')
  const fraction = fractionParts.join('').slice(0, 2)
  const numeric = Number(`${whole || '0'}${fraction ? `.${fraction}` : ''}`)
  return Number.isFinite(numeric) ? Math.max(0, numeric) : 0
}

const formatPriceInput = (value) => Number(value || 0).toLocaleString('en-US', {
  minimumFractionDigits: 0,
  maximumFractionDigits: 2
})

const updateFlexiblePrice = (item, value) => {
  flexiblePriceInputs.value[item.product.id] = value
  item.unitPrice = parsePriceInput(value)
}

const formatFlexiblePriceInput = (item) => {
  flexiblePriceInputs.value[item.product.id] = formatPriceInput(item.unitPrice)
}

const sendToRoom = async () => {
  if (!canPostHousekeepingBill.value) {
    uiStore.showToast('Bạn không có quyền lập hóa đơn dịch vụ.', 'warning')
    return
  }
  if (isPostBlocked.value) {
    uiStore.showToast(postBlockMessage.value, 'warning')
    return
  }
  if (!form.value.roomId) {
    uiStore.showToast('Vui lòng chọn phòng / khách trước khi gửi.', 'warning')
    return
  }
  if (!form.value.date) {
    uiStore.showToast('Vui lòng chọn ngày post bill.', 'warning')
    return
  }
  const isSystemDatePost = Boolean(systemDate.value) && form.value.date === systemDate.value
  if (!isSystemDatePost && selectedStayMinDate.value && form.value.date < selectedStayMinDate.value) {
    uiStore.showToast(`Ngày post bill không được trước ngày đến (${formatDateDisplay(selectedStayMinDate.value)}) của phòng.`, 'warning')
    return
  }
  if (!isSystemDatePost && selectedStayMaxDate.value && form.value.date > selectedStayMaxDate.value) {
    uiStore.showToast(`Ngày post bill không được sau ngày đi (${formatDateDisplay(selectedStayMaxDate.value)}) của phòng.`, 'warning')
    return
  }
  if (cart.value.length === 0) {
    uiStore.showToast('Vui lòng chọn ít nhất 1 sản phẩm/dịch vụ.', 'warning')
    return
  }

  const confirmed = await uiStore.confirm({
    title: 'Xác nhận gửi bill',
    message: `Bạn có chắc chắn muốn gửi hóa đơn trị giá ${formatCurrency(grandTotal.value)} VNĐ về phòng không?`
  })
  if (!confirmed) return

  isSending.value = true
  try {
    const groupedBillsMap = {}
    cart.value.forEach(item => {
      const prod = item.product || item
      const groupKey = productGroup[prod.id] || currentTab.value
      if (!groupedBillsMap[groupKey]) {
        groupedBillsMap[groupKey] = []
      }
      const unitPrice = Number(item.unitPrice ?? prod.price) || 0
      const rowCalc = calcRow(item)
      const qtyVal = Number(item.qty) || 1
      const itemTax = Number(prod.tax_percent ?? prod.tax) || 0
      const itemSpecialTax = Number(prod.special_tax_percent ?? prod.special_tax) || 0
      const itemSvcCharge = Number(prod.service_charge_percent ?? prod.service_charge) || 0
      groupedBillsMap[groupKey].push({
        id: prod.id,
        code: prod.product_code || prod.code || prod.id,
        name: prod.name || 'Sản phẩm buồng phòng',
        qty: qtyVal,
        price: unitPrice,
        discPct: item.discPct || 0,
        net_price: qtyVal ? (rowCalc.net / qtyVal) : unitPrice,
        tax: itemTax,
        special_tax: itemSpecialTax,
        service_charge: itemSvcCharge,
        unit: prod.unit || prod.unit_name || prod.dvt || 'Cái'
        ,original_rate: unitPrice
        ,discount_pct: form.value.isFree ? 100 : (discountMode.value === 'gg' ? Math.min(100, Math.max(0, (Number(globalPct.value) || 0) + (Number(item.discPct) || 0))) : 0)
        ,discount_amount: form.value.isFree ? rowCalc.base : (discountMode.value === 'gg' ? rowCalc.discAmt : 0)
        ,increase_pct: discountMode.value === 'pt' ? Math.min(100, Math.max(0, (Number(globalPct.value) || 0) + (Number(item.discPct) || 0))) : 0
        ,increase_amount: discountMode.value === 'pt' ? rowCalc.discAmt : 0
        ,total_amount: rowCalc.net
        ,product_group_id: prod.product_category_id || prod.product_group_id || null
      })
    })

    const billsPayload = Object.entries(groupedBillsMap).map(([grp, items]) => ({
      group: grp,
      items: items
    }))

    const res = await http.post('/booking-room-services/post-housekeeping-bill', {
      service_bill_id: props.initialAdjustment?.serviceBillId || null,
      booking_room_id: form.value.roomId,
      guest_id: form.value.guestId || null,
      department: props.department || 'HK',
      posting_source: props.postingSource || 'HK',
      service_date: form.value.date,
      folio: form.value.folio,
      is_free: form.value.isFree,
      note: form.value.note,
      bills: billsPayload
    })

    if (res.data?.success) {
      uiStore.showToast('Đã gửi hóa đơn dịch vụ về phòng thành công!', 'success')
      // Báo màn Hóa đơn đang mở ở tab khác tải lại bill vừa post, không cần F5.
      if (!notifyBookingsUpdated(selectedOption.value?.bookingId) && typeof BroadcastChannel !== 'undefined') {
        // Folio phòng ảo không có booking: vẫn báo chung để Hóa đơn tải lại.
        const bc = new BroadcastChannel('pms-room-updates')
        bc.postMessage({ type: 'rooms-updated', source: 'housekeeping' })
        bc.close()
      }
      emit('success', {
        roomId: form.value.roomId,
        totalAmount: grandTotal.value,
        data: res.data.data
      })
      cart.value = []
      form.value.note = ''
      if (props.isModal) {
        emit('close')
      }
    } else {
      uiStore.showToast(res.data?.message || 'Có lỗi xảy ra khi lưu bill.', 'error')
    }
  } catch (err) {
    console.error('Lỗi khi post bill:', err)
    uiStore.showToast(err.response?.data?.message || 'Lỗi hệ thống khi gửi hóa đơn về phòng.', 'error')
  } finally {
    isSending.value = false
  }
}

const formatCurrency = (n) => {
  return Math.round(n || 0).toLocaleString('en-US')
}
</script>

<style scoped>
/* Scoped custom styling mirroring original design */
::-webkit-scrollbar {
  width: 5px;
  height: 5px;
}
::-webkit-scrollbar-track {
  background: transparent;
}
::-webkit-scrollbar-thumb {
  background: #cbd5e1;
  border-radius: 4px;
}
::-webkit-scrollbar-thumb:hover {
  background: #94a3b8;
}
</style>
