<script setup>
// Task 473 (note 4/12): bảng ma trận phân quyền dùng chung cho "Vai trò & Phân quyền" và "Sửa ứng dụng → Cấu hình".
// Phân quyền màn hình 08/12 (góp ý lần 3, theo khung hệ thống cũ): mỗi phân hệ có danh sách màn hình và quyền riêng;
// mỗi màn: Xem / Thêm / Sửa / Xóa + "Chức năng khác"; nút "+ Thêm màn hình" cạnh từng phân hệ.
import { computed, ref } from 'vue'
import {
  buildModuleMatrix, filterModuleMatrix, toggleCell, featureState, toggleAllFeatures, sectionState, setSectionState, MATRIX_ACTIONS, hasAccessMode,
} from '@/utils/permission-menu-matrix.js'

const props = defineProps({
  // { [module]: [permission] } - các permission được sửa trực tiếp (trường granted).
  groups: { type: Object, default: () => ({}) },
  // Hiện nút "+ Thêm màn hình" (màn Vai trò & Phân quyền).
  canAddScreen: { type: Boolean, default: false },
  // Cấu hình menu phân hệ (module_menu_items): chế độ Đầy đủ / Chỉ xem của màn mở ở phân hệ khác (task 575).
  menuItems: { type: Array, default: () => [] },
})
const emit = defineEmits(['add-screen', 'set-mode', 'remove-screen'])
const modeOf = (section, row) => props.menuItems.find(item => item.module_route === section.route && item.tab === row.tab)?.access_mode || 'full'

const ACTION_HEADERS = { view: 'Xem', add: 'Thêm', edit: 'Sửa', delete: 'Xóa' }
const query = ref('')
const collapsed = ref({})
const matrix = computed(() => buildModuleMatrix(props.groups))
const sections = computed(() => filterModuleMatrix(matrix.value, query.value))
const toggleCollapse = (key) => { collapsed.value = { ...collapsed.value, [key]: !collapsed.value[key] } }
const headerTitle = (section) => (section.access
  ? `Tích: được vào phân hệ ${section.label}. Bỏ tích: không thấy phân hệ ${section.label}.`
  : 'Tích / bỏ tích quyền Xem mọi màn hình trong nhóm này')
</script>

<template>
  <div class="space-y-3">
    <input
      v-model="query"
      type="text"
      data-testid="permission-matrix-search"
      placeholder="Tìm màn hình hoặc chức năng..."
      class="w-72 border border-slate-300 rounded-md px-2 py-1.5 text-xs bg-white focus:outline-sky-500"
    />

    <section
      v-for="section in sections"
      :key="section.key"
      class="border border-slate-200 rounded-md overflow-hidden bg-white shadow-2xs"
      data-testid="permission-section"
    >
      <div class="flex items-center gap-2.5 px-3 py-2 bg-slate-100/90 border-b border-slate-200">
        <button
          type="button"
          class="w-4 h-4 rounded-xs bg-[#72c6e6] text-white flex items-center justify-center font-black text-xs shrink-0 leading-none border-none cursor-pointer"
          @click="toggleCollapse(section.key)"
        >{{ collapsed[section.key] ? '+' : '-' }}</button>
        <label class="flex items-center gap-2 cursor-pointer" :title="headerTitle(section)">
          <input
            type="checkbox"
            data-testid="module-access-toggle"
            class="w-4 h-4 accent-sky-500 cursor-pointer"
            :checked="sectionState(section) === 'all'"
            :indeterminate.prop="sectionState(section) === 'some'"
            @change="setSectionState(section, $event.target.checked)"
          />
          <span class="font-bold text-slate-800 text-xs uppercase tracking-wide">{{ section.label }}</span>
        </label>
        <button
          v-if="canAddScreen && section.route"
          type="button"
          data-testid="add-module-screen-btn"
          class="btn-pms-secondary h-7 px-2.5 text-xs"
          :disabled="!section.borrowable?.length"
          :class="{ 'opacity-50 cursor-not-allowed': !section.borrowable?.length }"
          :title="section.borrowable?.length ? 'Thêm màn hình của phân hệ khác vào phân hệ này' : 'Phân hệ này đã có đủ các màn hình có thể thêm.'"
          @click="emit('add-screen', section)"
        >+ Thêm màn hình</button>
      </div>

      <table v-if="!collapsed[section.key]" class="w-full border-collapse text-xs table-fixed">
        <colgroup>
          <col class="w-[24%]" />
          <col class="w-14" /><col class="w-14" /><col class="w-14" /><col class="w-14" />
          <col />
        </colgroup>
        <thead>
          <tr class="bg-slate-50 text-[#000000D9] font-semibold">
            <th class="text-left p-2 pl-4 border border-slate-200">Màn hình</th>
            <th v-for="action in MATRIX_ACTIONS" :key="action" class="text-center p-2 border border-slate-200">{{ ACTION_HEADERS[action] }}</th>
            <th class="text-left p-2 border border-slate-200">Chức năng khác</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in section.rows" :key="row.key" class="align-top hover:bg-slate-50/80" data-testid="permission-screen-line">
            <td class="p-2 pl-4 border border-slate-200 font-semibold text-[#000000D9]">
              <div>{{ row.label }}</div>
              <div v-if="canAddScreen && (hasAccessMode(section, row) || row.added)" class="flex items-center gap-2 mt-1 font-normal">
                <select
                  v-if="hasAccessMode(section, row)"
                  :value="modeOf(section, row)"
                  data-testid="screen-access-mode"
                  title="Áp dụng cho mọi vai trò: Chỉ xem = xem được dữ liệu, mọi thao tác thay đổi dữ liệu từ màn này đều bị chặn."
                  class="h-7 border border-slate-300 rounded-md px-1 text-xs bg-white text-[#000000D9]"
                  @change="emit('set-mode', section, row, $event.target.value)"
                >
                  <option value="full">Đầy đủ thao tác</option>
                  <option value="view_only">Chỉ xem, không thao tác</option>
                </select>
                <button
                  v-if="row.added"
                  type="button"
                  data-testid="remove-module-screen-btn"
                  class="btn-pms-danger h-7 px-2 text-xs"
                  @click="emit('remove-screen', section, row)"
                >Gỡ</button>
              </div>
            </td>
            <td v-for="action in MATRIX_ACTIONS" :key="action" class="text-center p-2 border border-slate-200">
              <input
                v-if="row.actions[action]"
                type="checkbox"
                :data-testid="'permission-action-' + action"
                class="w-4 h-4 accent-sky-500 cursor-pointer"
                :checked="row.actions[action].granted"
                :title="row.actions[action].name"
                @change="toggleCell(section, row, row.actions[action], $event.target.checked)"
              />
              <span v-else class="text-slate-300">—</span>
            </td>
            <td class="p-2 border border-slate-200">
              <div v-if="row.features.length" class="flex flex-wrap items-center gap-x-3 gap-y-1.5" data-testid="permission-feature-list">
                <label v-if="row.features.length > 1" class="inline-flex items-center gap-1 cursor-pointer font-semibold text-sky-700 pr-2 border-r border-slate-200">
                  <input
                    type="checkbox"
                    data-testid="permission-feature-all"
                    class="w-3.5 h-3.5 accent-sky-500 cursor-pointer"
                    :checked="featureState(row) === 'all'"
                    :indeterminate.prop="featureState(row) === 'some'"
                    @change="toggleAllFeatures(section, row, $event.target.checked)"
                  />
                  Tất cả
                </label>
                <label
                  v-for="permission in row.features"
                  :key="permission.id || permission.code"
                  data-testid="permission-feature-chip"
                  class="inline-flex items-center gap-1 cursor-pointer"
                  :class="permission.granted ? 'text-[#000000D9]' : 'text-slate-500'"
                >
                  <input
                    type="checkbox"
                    data-testid="permission-feature-checkbox"
                    class="w-3.5 h-3.5 accent-sky-500 cursor-pointer"
                    :checked="permission.granted"
                    @change="toggleCell(section, row, permission, $event.target.checked)"
                  />
                  {{ permission.name }}
                </label>
              </div>
              <span v-else class="text-slate-300">—</span>
            </td>
          </tr>
        </tbody>
      </table>
    </section>

    <div v-if="!sections.length" class="p-12 text-center text-slate-400 font-medium">
      {{ query.trim() ? 'Không tìm thấy màn hình hoặc chức năng phù hợp' : 'Ứng dụng chưa có phân hệ hoặc màn hình nào được cấu hình' }}
    </div>
  </div>
</template>
