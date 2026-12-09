<template>
    <div class="sale-reminders" :class="{ 'sale-reminders--open': isOpen }">
        <button
            type="button"
            class="sale-reminders__launcher"
            :class="{ 'is-urgent': hasTomorrowReminder }"
            :aria-expanded="isOpen"
            aria-controls="sale-reminders-panel"
            @click="togglePanel"
        >
            <span class="sale-reminders__launcher-icon">
                <i class="fa-regular fa-calendar-check"></i>
            </span>
            <span class="sale-reminders__launcher-label">Напоминания</span>
            <span v-if="reminders.length" class="sale-reminders__badge">
                {{ reminders.length > 99 ? '99+' : reminders.length }}
            </span>
            <span v-if="hasTomorrowReminder" class="sale-reminders__pulse" aria-hidden="true"></span>
        </button>

        <Transition name="reminders-panel">
            <section
                v-if="isOpen"
                id="sale-reminders-panel"
                class="sale-reminders__panel"
                aria-label="Напоминания о предстоящих сделках"
            >
                <header class="sale-reminders__header">
                    <div class="sale-reminders__header-icon">
                        <i class="fa-regular fa-bell"></i>
                    </div>
                    <div class="sale-reminders__header-copy">
                        <strong>Предстоящие сделки</strong>
                        <small>План на ближайшие 30 дней</small>
                    </div>
                    <button class="sale-reminders__close" type="button" aria-label="Закрыть" @click="isOpen = false">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>

                <div v-if="loading" class="sale-reminders__state">
                    <span class="sale-reminders__spinner"></span>
                    Загружаем напоминания…
                </div>

                <div v-else-if="error" class="sale-reminders__state sale-reminders__state--error">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <span>{{ error }}</span>
                    <button type="button" @click="fetchReminders">Повторить</button>
                </div>

                <div v-else-if="!reminders.length" class="sale-reminders__state sale-reminders__state--empty">
                    <i class="fa-regular fa-calendar-check"></i>
                    <strong>Пока всё спокойно</strong>
                    <span>На ближайшие 30 дней запланированных сделок нет.</span>
                </div>

                <div v-else class="sale-reminders__list">
                    <article
                        v-for="sale in reminders"
                        :key="sale.id"
                        class="sale-reminders__item"
                        :class="{ 'is-near': daysUntil(sale.planned_delivery_date) <= 1 }"
                        role="button"
                        tabindex="0"
                        @click="openSale(sale)"
                        @keydown.enter.prevent="openSale(sale)"
                        @keydown.space.prevent="openSale(sale)"
                        :aria-label="`Открыть сделку ${sale.title || '#' + sale.id} в планировщике`"
                    >
                        <div class="sale-reminders__date">
                            <strong>{{ formatDay(sale.planned_delivery_date) }}</strong>
                            <small>{{ formatMonth(sale.planned_delivery_date) }}</small>
                        </div>
                        <div class="sale-reminders__item-copy">
                            <strong>{{ sale.title || `Сделка #${sale.id}` }}</strong>
                            <small>Сделка #{{ sale.id }}</small>
                            <span v-if="daysUntil(sale.planned_delivery_date) === 0" class="sale-reminders__tag is-today">Сегодня</span>
                            <span v-else-if="daysUntil(sale.planned_delivery_date) === 1" class="sale-reminders__tag is-tomorrow">Завтра</span>
                            <span v-else class="sale-reminders__tag">Через {{ daysUntil(sale.planned_delivery_date) }} дн.</span>
                        </div>
                        <i class="fa-solid fa-chevron-right sale-reminders__item-arrow"></i>
                    </article>
                </div>

                <footer class="sale-reminders__footer">
                    <span><i class="fa-solid fa-shield-halved"></i> Только ваши сделки</span>
                    <button type="button" :disabled="loading" @click="fetchReminders" title="Обновить">
                        <i class="fa-solid fa-rotate" :class="{ 'fa-spin': loading }"></i>
                    </button>
                </footer>
            </section>
        </Transition>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { makeAxiosFactory } from '@/stores/utillites/makeAxiosFactory'

const router = useRouter()
const isOpen = ref(false)
const loading = ref(false)
const error = ref('')
const reminders = ref([])

const hasTomorrowReminder = computed(() =>
    reminders.value.some(sale => daysUntil(sale.planned_delivery_date) <= 1)
)

function parseLocalDate(value) {
    if (!value) return null
    const parts = String(value).slice(0, 10).split('-').map(Number)
    if (parts.length !== 3 || parts.some(Number.isNaN)) return null
    return new Date(parts[0], parts[1] - 1, parts[2])
}

function daysUntil(value) {
    const date = parseLocalDate(value)
    if (!date) return 9999
    const today = new Date()
    today.setHours(0, 0, 0, 0)
    return Math.round((date.getTime() - today.getTime()) / 86400000)
}

function formatDay(value) {
    return parseLocalDate(value)?.toLocaleDateString('ru-RU', { day: '2-digit' }) || '—'
}

function formatMonth(value) {
    return parseLocalDate(value)?.toLocaleDateString('ru-RU', { month: 'short' }) || ''
}

function togglePanel() {
    isOpen.value = !isOpen.value
}

function openSale(sale) {
    isOpen.value = false
    router.push({
        name: 'DeliveryPlanning',
        query: {
            sale_id: sale.id,
            sale_date: String(sale.planned_delivery_date || '').slice(0, 10),
        },
    })
}

async function fetchReminders() {
    loading.value = true
    error.value = ''
    try {
        const { data } = await makeAxiosFactory('/sales/upcoming-reminders', 'GET')
        reminders.value = Array.isArray(data?.sales) ? data.sales : []
    } catch (e) {
        console.error('Не удалось загрузить напоминания о сделках:', e)
        error.value = e?.response?.data?.message || 'Не удалось загрузить напоминания.'
    } finally {
        loading.value = false
    }
}

onMounted(fetchReminders)
</script>

<style scoped>
.sale-reminders { position: fixed; right: 24px; bottom: 24px; z-index: 1080; font-family: inherit; }
.sale-reminders__launcher { position: relative; display: inline-flex; align-items: center; gap: 10px; min-height: 54px; padding: 9px 16px 9px 10px; border: 1px solid rgba(255,255,255,.18); border-radius: 17px; color: #fff; background: linear-gradient(135deg,#193a72,#2457d6); box-shadow: 0 10px 32px rgba(23,59,145,.28); font-weight: 700; transition: transform .2s, box-shadow .2s; }
.sale-reminders__launcher:hover { transform: translateY(-2px); box-shadow: 0 14px 36px rgba(23,59,145,.36); }
.sale-reminders__launcher-icon { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 11px; background: rgba(255,255,255,.16); font-size: 17px; }
.sale-reminders__badge { display: grid; place-items: center; min-width: 23px; height: 23px; padding: 0 6px; border-radius: 99px; color: #173b78; background: #fff; font-size: 11px; font-weight: 800; }
.sale-reminders__launcher.is-urgent { animation: reminder-attention 1.8s ease-in-out infinite; }
.sale-reminders__pulse { position: absolute; top: -4px; right: -4px; width: 12px; height: 12px; border: 2px solid #fff; border-radius: 50%; background: #ff5b5b; }
.sale-reminders__panel { position: absolute; right: 0; bottom: 68px; display: flex; flex-direction: column; width: min(390px, calc(100vw - 28px)); max-height: min(570px, calc(100vh - 120px)); overflow: hidden; border: 1px solid #e4eaf3; border-radius: 20px; background: #fff; color: #17233b; box-shadow: 0 18px 60px rgba(20,35,65,.2); }
.sale-reminders__header { display: flex; align-items: center; gap: 11px; padding: 17px; color: #fff; background: linear-gradient(115deg,#18386e,#2457d6); }
.sale-reminders__header-icon { display: grid; place-items: center; width: 39px; height: 39px; border-radius: 12px; background: rgba(255,255,255,.15); font-size: 17px; }
.sale-reminders__header-copy { display: flex; flex: 1; flex-direction: column; gap: 3px; }
.sale-reminders__header-copy strong { font-size: 14px; }
.sale-reminders__header-copy small { color: rgba(255,255,255,.76); font-size: 11px; }
.sale-reminders__close,.sale-reminders__footer button { display: grid; place-items: center; width: 32px; height: 32px; border: 0; border-radius: 9px; color: inherit; background: rgba(255,255,255,.14); }
.sale-reminders__list { overflow-y: auto; padding: 7px 12px; }
.sale-reminders__item { cursor: pointer; display: flex; align-items: center; gap: 12px; padding: 12px 5px; border-bottom: 1px solid #edf0f5; }
.sale-reminders__item:last-child { border-bottom: 0; }
.sale-reminders__item:hover { background: #f5f8ff; }
.sale-reminders__item:focus-visible { outline: 2px solid #4776e6; outline-offset: -2px; border-radius: 10px; }
.sale-reminders__item.is-near { margin: 3px 0; padding-inline: 9px; border: 1px solid #ffe0bd; border-radius: 12px; background: #fff9f2; }
.sale-reminders__date { display: flex; flex: 0 0 48px; flex-direction: column; align-items: center; justify-content: center; width: 48px; height: 48px; border-radius: 13px; color: #2457d6; background: #edf3ff; }
.sale-reminders__date strong { font-size: 19px; line-height: 1.1; }
.sale-reminders__date small { font-size: 10px; text-transform: uppercase; }
.sale-reminders__item-copy { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 3px; }
.sale-reminders__item-copy strong { overflow: hidden; color: #17233b; font-size: 13px; text-overflow: ellipsis; white-space: nowrap; }
.sale-reminders__item-copy small { color: #8490a3; font-size: 10px; }
.sale-reminders__tag { align-self: flex-start; padding: 2px 7px; border-radius: 99px; color: #53647d; background: #eef1f6; font-size: 10px; font-weight: 700; }
.sale-reminders__tag.is-today { color: #a52e2e; background: #ffe5e5; }
.sale-reminders__tag.is-tomorrow { color: #a85a0a; background: #ffedda; }
.sale-reminders__item-arrow { color: #aab4c3; font-size: 11px; }
.sale-reminders__state { display: flex; min-height: 155px; flex-direction: column; align-items: center; justify-content: center; gap: 9px; padding: 22px; color: #718096; text-align: center; font-size: 12px; }
.sale-reminders__state > i { color: #9aa8bb; font-size: 26px; }
.sale-reminders__state strong { color: #263650; font-size: 14px; }
.sale-reminders__state--error { color: #a33b3b; }
.sale-reminders__state--error button { padding: 6px 12px; border: 0; border-radius: 8px; color: #fff; background: #b64040; }
.sale-reminders__spinner { width: 22px; height: 22px; border: 2px solid #dce5f4; border-top-color: #2457d6; border-radius: 50%; animation: reminder-spin .7s linear infinite; }
.sale-reminders__footer { display: flex; align-items: center; justify-content: space-between; padding: 10px 14px; border-top: 1px solid #edf0f5; color: #8290a4; font-size: 10px; }
.sale-reminders__footer span { display: flex; align-items: center; gap: 6px; }
.sale-reminders__footer span i { color: #2f9b72; }
.sale-reminders__footer button { color: #53647d; background: #f0f3f8; }
.reminders-panel-enter-active,.reminders-panel-leave-active { transition: opacity .18s ease, transform .18s ease; transform-origin: bottom right; }
.reminders-panel-enter-from,.reminders-panel-leave-to { opacity: 0; transform: translateY(10px) scale(.97); }
@keyframes reminder-attention { 0%,100% { transform: translateY(0); box-shadow: 0 10px 32px rgba(23,59,145,.28); } 50% { transform: translateY(-3px); box-shadow: 0 13px 38px rgba(255,116,45,.4); } }
@keyframes reminder-spin { to { transform: rotate(360deg); } }
@media (max-width: 575px) { .sale-reminders { right: 12px; bottom: 12px; } .sale-reminders__launcher { min-height: 50px; } .sale-reminders__panel { bottom: 62px; max-height: calc(100vh - 95px); } }
@media (prefers-reduced-motion: reduce) { .sale-reminders__launcher.is-urgent { animation: none; } *,*::before,*::after { transition-duration: .01ms !important; } }
</style>
