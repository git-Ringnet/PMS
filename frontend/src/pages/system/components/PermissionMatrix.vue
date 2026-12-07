<script setup>
// Task 473 (note 4/12): bảng ma trận phân quyền dùng chung cho "Vai trò & Phân quyền" và "Sửa ứng dụng → Cấu hình",
// để hai màn luôn giống nhau (tách Đặt phòng / Lễ tân, ô "Được truy cập phân hệ", mô tả từng ô quyền).
import { computed, ref } from 'vue'
import { PERMISSION_MODULE_LABELS } from '@/utils/screen-permissions'
import { moduleAccessState, setModuleAccess } from '@/utils/role-module-access.js'
import { buildScreenRows, actionCaption, filterScreenRows, togglePermissionAction } from '@/utils/permission-matrix.js'

const props = defineProps({
  // { [module]: [permission] } - các permission được sửa trực tiếp (trường granted), giống cách hai màn cũ đang làm.
  groups: { type: Object, default: () => ({}) },
})

const MODULE_LABELS = { REPORT: 'REPORT - Xem báo cáo (theo Danh mục báo cáo)', ...PERMISSION_MODULE_LABELS }
const query = ref('')

const sections = computed(() => Object.entries(props.groups || {}).map(([module, permissions]) => {
  const rows = buildScreenRows(permissions)
  return { module, permissions, rows, visibleRows: filterScreenRows(rows, query.value) }
}).filter(section => !query.value.trim() || section.visibleRows.length))

const access = (section) => moduleAccessState(section.permissions)
</script>

<template>
  <div class="space-y-4">
    <div class="flex items-center gap-2">
      <input
        v-model="query"
        type="text"
        data-testid="permission-matrix-search"
        placeholder="Tìm màn hình hoặc quyền..."
        class="w-72 border border-slate-300 rounded-md px-2 py-1.5 text-xs bg-white focus:outline-sky-500"
      />
    </div>

    <section
      v-for="section in sections"
      :key="section.module"
      class="border border-slate-200 rounded-md overflow-hidden bg-white shadow-2xs"
    >
      <div class="flex items-center gap-2.5 px-3 py-2 bg-slate-100/90 border-b border-slate-200">
        <span class="w-3.5 h-3.5 rounded-xs bg-[#72c6e6] text-white flex items-center justify-center font-black text-[10px] shrink-0 leading-none">-</span>
        <span class="font-bold text-slate-800 text-xs uppercase tracking-wide">{{ MODULE_LABELS[section.module] || section.module }}</span>
        <label class="ml-auto flex items-center gap-1.5 text-xs font-semibold text-[#000000D9] cursor-pointer" :title="section.module === 'REPORT' ? 'Cho xem tất cả báo cáo' : 'Tích: vai trò được vào phân hệ này (xem tất cả màn hình). Bỏ tích: không được vào phân hệ.'">
          <input
            type="checkbox"
            data-testid="module-access-toggle"
            class="w-3.5 h-3.5 accent-sky-500"
            :checked="access(section) === 'all'"
            :indeterminate.prop="access(section) === 'some'"
            @change="setModuleAccess(section.permissions, $event.target.checked)"
          />
          <span v-if="section.module === 'REPORT'">Cho xem tất cả báo cáo</span>
          <span v-else>Được truy cập phân hệ</span>
        </label>
      </div>

      <table class="w-full border-collapse text-xs">
        <thead>
          <tr class="bg-slate-50 text-slate-600 font-bold border-b border-slate-100">
            <th class="text-center p-2.5 pl-6 align-middle border-r border-slate-200 border">Màn Hình</th>
            <th class="w-20 text-center p-2.5 align-middle border-r border-slate-200 border">View</th>
            <th class="w-20 text-center p-2.5 align-middle border-r border-slate-200 border">Add</th>
            <th class="w-20 text-center p-2.5 align-middle border-r border-slate-200 border">Delete</th>
            <th class="w-20 text-center p-2.5 align-middle border-r border-slate-200 border">Edit</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="row in section.visibleRows" :key="row.key" class="hover:bg-slate-50/80 transition-colors">
            <td class="p-2.5 pl-6 border-slate-200">
              <span class="font-semibold text-slate-800">{{ row.name }}</span>
              <small v-if="row.path" class="block text-slate-400 text-[10px]">{{ row.path }}</small>
              <span v-if="actionCaption(row)" class="block text-slate-500 text-xs font-normal">{{ actionCaption(row) }}</span>
            </td>
            <td v-for="action in ['view', 'add', 'delete', 'edit']" :key="action" class="text-center p-2.5 border-slate-200">
              <input
                v-if="row.actions[action]"
                type="checkbox"
                :checked="row.actions[action].granted"
                :title="row.actions[action].name"
                @change="togglePermissionAction(row, action, $event.target.checked)"
                class="w-4 h-4 rounded border-slate-300 text-sky-500 accent-sky-500 cursor-pointer"
              />
              <span v-else class="text-slate-200 text-xs">—</span>
            </td>
          </tr>
          <tr v-if="!section.rows.length">
            <td colspan="5" class="p-4 text-center text-slate-400 text-xs italic border-slate-200">Chưa có màn hình nào trong phân hệ này</td>
          </tr>
        </tbody>
      </table>
    </section>

    <div v-if="!sections.length" class="p-12 text-center text-slate-400 font-medium">
      {{ query.trim() ? 'Không tìm thấy màn hình hoặc quyền phù hợp' : 'Ứng dụng chưa có phân hệ hoặc màn hình nào được cấu hình' }}
    </div>
  </div>
</template>
