import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import './style.css'
import { installRequiredFieldHighlighter } from './utils/required-field-highlighter'
import { installBroadcastOrigin } from './utils/broadcast-origin'
import { installTranslator, refreshScreenScope } from './utils/translator'
import { featureDirective } from './directives/feature'
import { useAuthStore } from './stores/auth-store'

installBroadcastOrigin()

const app = createApp(App)

app.use(createPinia())
app.use(router)
// Phân quyền chức năng trong màn hình (08/12): v-feature tô xám nút không có quyền.
app.directive('feature', featureDirective)

app.mount('#app')

installRequiredFieldHighlighter()

// 09/12: quay lại tab trình duyệt thì nạp lại quyền (admin có thể vừa đổi phân quyền) -> nút không có quyền chuyển xám ngay.
const refreshOwnPermissions = () => { if (document.visibilityState === 'visible') useAuthStore().refreshPermissions({ minInterval: 15000 }) }
window.addEventListener('focus', refreshOwnPermissions)
document.addEventListener('visibilitychange', refreshOwnPermissions)
installTranslator()
// Task 524: bản dịch riêng theo màn hình → đổi màn hình thì dịch lại theo màn hình mới
router.afterEach(() => setTimeout(refreshScreenScope, 0))
