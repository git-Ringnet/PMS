import { onBeforeUnmount, ref, watch } from 'vue'
import { buildSampleProbe, fillSample, readSampleProbe } from '@/utils/report-designer-page'

/**
 * Hiện dữ liệu mẫu ngay trên trang thiết kế. Chỉ thay phần nhìn thấy; nội dung mẫu và bản lưu không đổi.
 * `request(html)` trả về HTML đã dựng của trang chỉ chứa các trường; `watchKey()` đổi thì lấy lại dữ liệu.
 */
export const useDesignerSampleData = ({ enabled, blocks, contentHtml, watchKey, request, onError }) => {
  const sample = ref(null)
  const loading = ref(false)
  let turn = 0
  let timer = null

  const load = async () => {
    const current = ++turn
    const probe = buildSampleProbe(contentHtml(), blocks())
    if (!probe.html) {
      sample.value = null
      loading.value = false
      return
    }
    loading.value = true
    try {
      const html = await request(probe.html)
      if (current === turn) sample.value = readSampleProbe(html, probe)
    } catch (error) {
      if (current === turn) {
        sample.value = null
        onError(error)
      }
    } finally {
      if (current === turn) loading.value = false
    }
  }

  const stop = () => {
    clearTimeout(timer)
    turn += 1
    sample.value = null
    loading.value = false
  }

  watch(() => (enabled() ? watchKey() : null), (key, previous) => {
    clearTimeout(timer)
    if (key === null) stop()
    else if (previous === null || previous === undefined) load()
    else timer = setTimeout(load, 800)
  }, { immediate: true })

  onBeforeUnmount(stop)

  return {
    sample,
    sampleLoading: loading,
    sampled: (text, source, rowIndex) => fillSample(text, sample.value, source, rowIndex),
    extraSampleRows: source => Math.max(0, (sample.value?.rows[source]?.length || 0) - 1),
  }
}
