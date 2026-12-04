/**
 * Task 573 (note 03/12): thông báo sau khi bấm Xóa nhân viên theo kết quả thật của API.
 * - deleted = true: đã xóa hẳn (nhân viên chưa có phát sinh thao tác).
 * - deleted = false: đã có phát sinh nên chỉ ngừng sử dụng, báo rõ lý do (trước đây vẫn báo "Xóa thành công").
 */
export function employeeDeleteToast(data) {
  if (data?.deleted === false) {
    return {
      message: data.message || 'Nhân viên đã có phát sinh thao tác nên không xóa được, đã chuyển sang ngừng sử dụng.',
      type: 'warning',
    }
  }
  return { message: data?.message || 'Đã xóa nhân viên.', type: 'success' }
}
