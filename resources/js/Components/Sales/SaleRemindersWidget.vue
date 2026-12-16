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
            <span v-if="totalReminderCount" class="sale-reminders__badge">
                {{ totalReminderCount > 99 ? '99+' : totalReminderCount }}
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
                        <strong>{{ selectedTab === 'active' ? 'Актуальные' : 'Не закрыто' }}</strong>
                        <small>{{
                                selectedTab === 'active' ? 'Предстоящие сделки и личные заметки' : 'Незакрытые сделки с истёкшим сроком в этом месяце'
                            }}</small>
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

                <div v-else class="sale-reminders__content">
                    <template v-if="selectedTab === 'active'">
                        <div v-if="!reminders.length && !notes.length"
                             class="sale-reminders__state sale-reminders__state--empty">
                            <i class="fa-regular fa-calendar-check"></i>
                            <strong>Пока всё спокойно</strong>
                            <span>На ближайшие 30 дней нет запланированных сделок и личных заметок.</span>
                        </div>

                        <div v-else>
                            <section v-if="reminders.length"
                                     class="sale-reminders__section sale-reminders__section--sales">
                                <div class="sale-reminders__section-heading">
                                    <span class="sale-reminders__section-icon"><i
                                        class="fa-solid fa-truck-fast"></i></span>
                                    <strong>Запланированные сделки</strong>
                                    <small>{{ reminders.length }}</small>
                                </div>

                                <div class="sale-reminders__list">
                                    <article
                                        v-for="sale in reminders"
                                        :key="`sale-${sale.id}`"
                                        class="sale-reminders__item sale-reminders__item--sale"
                                        :class="{ 'is-near': daysUntil(sale.actual_delivery_date) <= 1 }"
                                        role="button"
                                        tabindex="0"
                                        @click="openSale(sale)"
                                        @keydown.enter.prevent="openSale(sale)"
                                        @keydown.space.prevent="openSale(sale)"
                                        :aria-label="`Открыть сделку ${sale.title || '#' + sale.id} в планировщике`"
                                    >
                                        <div class="sale-reminders__date">
                                            <strong>{{ formatDay(sale.actual_delivery_date) }}</strong>
                                            <small>{{ formatMonth(sale.actual_delivery_date) }}</small>
                                        </div>
                                        <div class="sale-reminders__item-copy">
                                            <strong>{{ sale.title || `Сделка #${sale.id}` }}</strong>
                                            <small>Сделка #{{ sale.id }}</small>
                                            <span v-if="daysUntil(sale.actual_delivery_date) === 0"
                                                  class="sale-reminders__tag is-today">Сегодня</span>
                                            <span v-else-if="daysUntil(sale.actual_delivery_date) === 1"
                                                  class="sale-reminders__tag is-tomorrow">Завтра</span>
                                            <span v-else class="sale-reminders__tag">Через {{
                                                    daysUntil(sale.actual_delivery_date)
                                                }} дн.</span>
                                        </div>
                                        <i class="fa-solid fa-chevron-right sale-reminders__item-arrow"></i>
                                    </article>
                                </div>
                            </section>

                            <section v-if="notes.length" class="sale-reminders__section sale-reminders__section--notes">
                                <div class="sale-reminders__section-heading">
                                    <span class="sale-reminders__section-icon"><i class="fa-regular fa-note-sticky"></i></span>
                                    <strong>Личные заметки</strong>
                                    <small>{{ notes.length }}</small>
                                </div>

                                <div class="sale-reminders__list sale-reminders__list--notes">
                                    <article
                                        v-for="note in notes"
                                        :key="`note-${note.id}`"
                                        class="sale-reminders__item sale-reminders__item--note"
                                        :class="[
                                        `priority-${note.priority || 'normal'}`,
                                        { 'is-completed': Boolean(note.is_completed), 'is-near': daysUntil(note.note_date) <= 1 && !note.is_completed }
                                    ]"
                                        role="button"
                                        tabindex="0"
                                        @click="openNote(note)"
                                        @keydown.enter.prevent="openNote(note)"
                                        @keydown.space.prevent="openNote(note)"
                                        :aria-label="`Просмотреть заметку ${note.title || '#' + note.id}`"
                                    >
                                        <div class="sale-reminders__date sale-reminders__date--note">
                                            <strong>{{ formatDay(note.note_date) }}</strong>
                                            <small>{{ formatMonth(note.note_date) }}</small>
                                        </div>
                                        <div class="sale-reminders__item-copy">
                                            <strong>{{ note.title || `Заметка #${note.id}` }}</strong>
                                            <small v-if="note.body" class="sale-reminders__note-body">{{
                                                    note.body
                                                }}</small>
                                            <span class="sale-reminders__note-meta">
                                            <span class="sale-reminders__priority"
                                                  :class="`priority-${note.priority || 'normal'}`">
                                                {{ priorityLabel(note.priority) }}
                                            </span>
                                            <span v-if="note.is_completed" class="sale-reminders__completed">
                                                <i class="fa-solid fa-check"></i> Выполнено
                                            </span>
                                            <span v-else-if="daysUntil(note.note_date) === 0"
                                                  class="sale-reminders__tag is-today">Сегодня</span>
                                            <span v-else-if="daysUntil(note.note_date) === 1"
                                                  class="sale-reminders__tag is-tomorrow">Завтра</span>
                                            <span v-else-if="daysUntil(note.note_date) > 1" class="sale-reminders__tag">Через {{
                                                    daysUntil(note.note_date)
                                                }} дн.</span>
                                            <span v-else class="sale-reminders__tag">Просрочено</span>
                                        </span>
                                        </div>
                                        <i class="fa-regular fa-eye sale-reminders__item-arrow"></i>
                                    </article>
                                </div>
                            </section>
                        </div>
                    </template>
                    <template v-else>
                        <div v-if="!archivedReminders.length"
                             class="sale-reminders__state sale-reminders__state--empty">
                            <i class="fa-regular fa-folder-open"></i>
                            <strong>Архив пуст</strong>
                            <span>С начала месяца нет незакрытых сделок с истёкшей датой доставки.</span>
                        </div>
                        <section v-else class="sale-reminders__section sale-reminders__section--archive">
                            <div class="sale-reminders__section-heading">
                                <span class="sale-reminders__section-icon"><i
                                    class="fa-solid fa-box-archive"></i></span>
                                <strong>Срок доставки прошёл</strong>
                                <small>{{ archivedReminders.length }}</small>
                            </div>
                            <div class="sale-reminders__list">
                                <article
                                    v-for="sale in archivedReminders"
                                    :key="`archived-sale-${sale.id}`"
                                    class="sale-reminders__item sale-reminders__item--sale sale-reminders__item--archived"
                                    role="button"
                                    tabindex="0"
                                    @click="openSale(sale)"
                                    @keydown.enter.prevent="openSale(sale)"
                                    @keydown.space.prevent="openSale(sale)"
                                    :aria-label="`Открыть просроченную сделку ${sale.title || '#' + sale.id}`"
                                >
                                    <div class="sale-reminders__date sale-reminders__date--archived">
                                        <strong>{{ formatDay(sale.actual_delivery_date) }}</strong>
                                        <small>{{ formatMonth(sale.actual_delivery_date) }}</small>
                                    </div>
                                    <div class="sale-reminders__item-copy">
                                        <strong>{{ sale.title || `Сделка #${sale.id}` }}</strong>
                                        <small>Сделка #{{ sale.id }} · {{ statusLabel(sale.status) }}</small>
                                        <span class="sale-reminders__tag sale-reminders__tag--overdue">
                                            Просрочено на {{ Math.max(0, -daysUntil(sale.actual_delivery_date)) }} дн.
                                        </span>
                                    </div>
                                    <i class="fa-solid fa-chevron-right sale-reminders__item-arrow"></i>
                                </article>
                            </div>
                        </section>
                    </template>
                </div>
                <footer class="sale-reminders__footer sale-reminders__footer--tabs">
                    <div class="sale-reminders__tabs" role="tablist" aria-label="Раздел напоминаний">
                        <button type="button" role="tab" :aria-selected="selectedTab === 'active'"
                                :class="{ 'is-active': selectedTab === 'active' }" @click="selectedTab = 'active'">
                            <i class="fa-regular fa-bell"></i> Актуальные <span>{{ activeCount }}</span>
                        </button>
                        <button type="button" role="tab" :aria-selected="selectedTab === 'archive'"
                                :class="{ 'is-active': selectedTab === 'archive' }" @click="selectedTab = 'archive'">
                            <i class="fa-solid fa-box-archive"></i> Не закрыто <span>{{ archiveCount }}</span>
                        </button>
                    </div>
                    <button class="sale-reminders__refresh" type="button" :disabled="loading" @click="fetchReminders"
                            title="Обновить">
                        <i class="fa-solid fa-rotate" :class="{ 'fa-spin': loading }"></i>
                    </button>
                </footer>
            </section>
        </Transition>

        <!-- Модальное окно просмотра заметки: только чтение -->
        <Transition name="note-view">
            <div
                v-if="selectedNote"
                class="sale-reminders__modal-backdrop"
                @click.self="closeNote"
            >
                <section
                    class="sale-reminders__modal"
                    role="dialog"
                    aria-modal="true"
                    :aria-label="selectedNote.title || 'Просмотр заметки'"
                >
                    <header class="sale-reminders__modal-header">
                        <div class="sale-reminders__modal-heading">
                            <span class="sale-reminders__modal-icon">
                                <i class="fa-regular fa-note-sticky"></i>
                            </span>
                            <div>
                                <strong>Личная заметка</strong>
                                <small>{{ formatFullDate(selectedNote.note_date) }}</small>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="sale-reminders__modal-close"
                            aria-label="Закрыть"
                            @click="closeNote"
                        >
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </header>

                    <div class="sale-reminders__modal-content">
                        <h3>{{ selectedNote.title || `Заметка #${selectedNote.id}` }}</h3>
                        <div class="sale-reminders__modal-meta">
                            <span
                                class="sale-reminders__priority"
                                :class="`priority-${selectedNote.priority || 'normal'}`"
                            >
                                {{ priorityLabel(selectedNote.priority) }}
                            </span>
                            <span
                                v-if="selectedNote.is_completed"
                                class="sale-reminders__completed"
                            >
                                <i class="fa-solid fa-check"></i> Выполнено
                            </span>
                            <span v-else class="sale-reminders__modal-pending">
                                <i class="fa-regular fa-clock"></i> Не выполнено
                            </span>
                        </div>

                        <div class="sale-reminders__modal-body">
                            {{ selectedNote.body || 'Текст заметки не указан.' }}
                        </div>

                        <div v-if="selectedNote.sale_id" class="sale-reminders__modal-related">
                            <i class="fa-solid fa-link"></i>
                            Связанная сделка #{{ selectedNote.sale_id }}
                        </div>
                    </div>

                    <footer class="sale-reminders__modal-footer">
                        <button type="button" @click="closeNote">Закрыть</button>
                    </footer>
                </section>
            </div>
        </Transition>
    </div>
</template>

<script setup>
import {computed, onMounted, ref} from 'vue'
import {useRouter} from 'vue-router'
import {makeAxiosFactory} from '@/stores/utillites/makeAxiosFactory'

const router = useRouter()
const isOpen = ref(false)
const loading = ref(false)
const error = ref('')
const reminders = ref([])
const notes = ref([])
const selectedNote = ref(null)
const archivedReminders = ref([])
const selectedTab = ref('active')

const totalReminderCount = computed(() => reminders.value.length + notes.value.length)
const activeCount = computed(() => reminders.value.length + notes.value.length)
const archiveCount = computed(() => archivedReminders.value.length)

const hasTomorrowReminder = computed(() =>
    reminders.value.some(sale => daysUntil(sale.actual_delivery_date) <= 1) ||
    notes.value.some(note => !note.is_completed && daysUntil(note.note_date) <= 1)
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
    return parseLocalDate(value)?.toLocaleDateString('ru-RU', {day: '2-digit'}) || '—'
}

function formatMonth(value) {
    return parseLocalDate(value)?.toLocaleDateString('ru-RU', {month: 'short'}) || ''
}

function priorityLabel(priority) {
    return ({
        normal: 'Обычная',
        important: 'Важная',
        urgent: 'Срочная',
    })[priority] || 'Обычная'
}

function statusLabel(status) {
    return ({
        planned: 'Запланирована',
        pending: 'В работе',
        assigned: 'Назначена',
        delivered: 'Доставлена'
    })[status] || status || 'Не указан статус'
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
            sale_date: String(sale.actual_delivery_date || '').slice(0, 10),
        },
    })
}

function openNote(note) {
    // Открываем заметку только для просмотра, без перехода в планировщик.
    selectedNote.value = note
    isOpen.value = false
}

function closeNote() {
    selectedNote.value = null
}

function formatFullDate(value) {
    return parseLocalDate(value)?.toLocaleDateString('ru-RU', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }) || 'Дата не указана'
}

async function fetchReminders() {
    loading.value = true
    error.value = ''
    try {
        const {data} = await makeAxiosFactory('/sales/upcoming-reminders', 'GET')
        reminders.value = Array.isArray(data?.sales) ? data.sales : []
        notes.value = Array.isArray(data?.notes) ? data.notes : []
        archivedReminders.value = Array.isArray(data?.archived_sales) ? data.archived_sales : []
    } catch (e) {
        console.error('Не удалось загрузить напоминания:', e)
        error.value = e?.response?.data?.message || 'Не удалось загрузить напоминания.'
    } finally {
        loading.value = false
    }
}

onMounted(fetchReminders)
</script>

<style scoped>
.sale-reminders {
    position: fixed;
    right: 24px;
    bottom: 24px;
    z-index: 1080;
    font-family: inherit;
}

.sale-reminders__launcher {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    min-height: 54px;
    padding: 9px 16px 9px 10px;
    border: 1px solid rgba(255, 255, 255, .18);
    border-radius: 17px;
    color: #fff;
    background: linear-gradient(135deg, #193a72, #2457d6);
    box-shadow: 0 10px 32px rgba(23, 59, 145, .28);
    font-weight: 700;
    transition: transform .2s, box-shadow .2s;
}

.sale-reminders__launcher:hover {
    transform: translateY(-2px);
    box-shadow: 0 14px 36px rgba(23, 59, 145, .36);
}

.sale-reminders__launcher-icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    background: rgba(255, 255, 255, .16);
    font-size: 17px;
}

.sale-reminders__badge {
    display: grid;
    place-items: center;
    min-width: 23px;
    height: 23px;
    padding: 0 6px;
    border-radius: 99px;
    color: #173b78;
    background: #fff;
    font-size: 11px;
    font-weight: 800;
}

.sale-reminders__launcher.is-urgent {
    animation: reminder-attention 1.8s ease-in-out infinite;
}

.sale-reminders__pulse {
    position: absolute;
    top: -4px;
    right: -4px;
    width: 12px;
    height: 12px;
    border: 2px solid #fff;
    border-radius: 50%;
    background: #ff5b5b;
}

.sale-reminders__panel {
    position: absolute;
    right: 0;
    bottom: 68px;
    display: flex;
    flex-direction: column;
    width: min(390px, calc(100vw - 28px));
    max-height: min(570px, calc(100vh - 120px));
    overflow: hidden;
    border: 1px solid #e4eaf3;
    border-radius: 20px;
    background: #fff;
    color: #17233b;
    box-shadow: 0 18px 60px rgba(20, 35, 65, .2);
}

.sale-reminders__header {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 17px;
    color: #fff;
    background: linear-gradient(115deg, #18386e, #2457d6);
}

.sale-reminders__header-icon {
    display: grid;
    place-items: center;
    width: 39px;
    height: 39px;
    border-radius: 12px;
    background: rgba(255, 255, 255, .15);
    font-size: 17px;
}

.sale-reminders__header-copy {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 3px;
}

.sale-reminders__header-copy strong {
    font-size: 14px;
}

.sale-reminders__header-copy small {
    color: rgba(255, 255, 255, .76);
    font-size: 11px;
}

.sale-reminders__close, .sale-reminders__footer button {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 9px;
    color: inherit;
    background: rgba(255, 255, 255, .14);
}

.sale-reminders__content {
    overflow-y: auto;
}

.sale-reminders__section + .sale-reminders__section {
    margin-top: 5px;
    border-top: 1px solid #e8eaf1;
}

.sale-reminders__section-heading {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 13px 15px 5px;
    color: #64748b;
}

.sale-reminders__section-heading strong {
    color: #263650;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .045em;
}

.sale-reminders__section-heading small {
    display: grid;
    place-items: center;
    min-width: 20px;
    height: 20px;
    margin-left: auto;
    padding: 0 5px;
    border-radius: 99px;
    background: #edf1f8;
    color: #53647d;
    font-size: 10px;
    font-weight: 800;
}

.sale-reminders__section-icon {
    display: grid;
    place-items: center;
    width: 25px;
    height: 25px;
    border-radius: 8px;
    background: #edf3ff;
    color: #2457d6;
}

.sale-reminders__section--notes .sale-reminders__section-icon {
    color: #7651bd;
    background: #f1eaff;
}

.sale-reminders__list {
    padding: 5px 12px 9px;
}

.sale-reminders__list--notes {
    background: #fbfaff;
}

.sale-reminders__item--note {
    margin: 4px 0;
    padding: 10px 7px;
    border: 1px solid #eee8fa;
    border-left: 3px solid #9a78d4;
    border-radius: 12px;
    background: #fff;
}

.sale-reminders__item--note:hover {
    background: #f7f2ff;
}

.sale-reminders__date--note {
    color: #7651bd;
    background: #f1eaff;
}

.sale-reminders__note-body {
    display: -webkit-box;
    overflow: hidden;
    color: #7d8494 !important;
    font-size: 10px !important;
    line-height: 1.35;
    white-space: normal !important;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
}

.sale-reminders__note-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 5px;
    margin-top: 2px;
}

.sale-reminders__priority {
    padding: 2px 7px;
    border-radius: 99px;
    font-size: 9px;
    font-weight: 800;
}

.sale-reminders__priority.priority-normal {
    color: #58677d;
    background: #edf1f6;
}

.sale-reminders__priority.priority-important {
    color: #98610c;
    background: #fff1d7;
}

.sale-reminders__priority.priority-urgent {
    color: #a52e43;
    background: #ffe5eb;
}

.sale-reminders__completed {
    color: #25835e;
    font-size: 9px;
    font-weight: 700;
}

.sale-reminders__item--note.is-completed {
    opacity: .68;
    border-left-color: #68b58f;
    background: #f7fbf8;
}

.sale-reminders__item--note.is-completed .sale-reminders__item-copy > strong {
    color: #778477;
    text-decoration: line-through;
}

.sale-reminders__item--note.priority-important {
    border-left-color: #d7a13c;
}

.sale-reminders__item--note.priority-urgent {
    border-left-color: #dc647b;
}

.sale-reminders__item--note.is-near {
    border-color: #f0c6ce;
    border-left-color: #dc647b;
    background: #fff8f9;
}

.sale-reminders__item--note .sale-reminders__item-arrow {
    color: #987ac5;
}

.sale-reminders__item {
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 5px;
    border-bottom: 1px solid #edf0f5;
}

.sale-reminders__item:last-child {
    border-bottom: 0;
}

.sale-reminders__item:hover {
    background: #f5f8ff;
}

.sale-reminders__item:focus-visible {
    outline: 2px solid #4776e6;
    outline-offset: -2px;
    border-radius: 10px;
}

.sale-reminders__item.is-near {
    margin: 3px 0;
    padding-inline: 9px;
    border: 1px solid #ffe0bd;
    border-radius: 12px;
    background: #fff9f2;
}

.sale-reminders__date {
    display: flex;
    flex: 0 0 48px;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 48px;
    height: 48px;
    border-radius: 13px;
    color: #2457d6;
    background: #edf3ff;
}

.sale-reminders__date strong {
    font-size: 19px;
    line-height: 1.1;
}

.sale-reminders__date small {
    font-size: 10px;
    text-transform: uppercase;
}

.sale-reminders__item-copy {
    display: flex;
    min-width: 0;
    flex: 1;
    flex-direction: column;
    gap: 3px;
}

.sale-reminders__item-copy strong {
    overflow: hidden;
    color: #17233b;
    font-size: 13px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.sale-reminders__item-copy small {
    color: #8490a3;
    font-size: 10px;
}

.sale-reminders__tag {
    align-self: flex-start;
    padding: 2px 7px;
    border-radius: 99px;
    color: #53647d;
    background: #eef1f6;
    font-size: 10px;
    font-weight: 700;
}

.sale-reminders__tag.is-today {
    color: #a52e2e;
    background: #ffe5e5;
}

.sale-reminders__tag.is-tomorrow {
    color: #a85a0a;
    background: #ffedda;
}

.sale-reminders__item-arrow {
    color: #aab4c3;
    font-size: 11px;
}

.sale-reminders__state {
    display: flex;
    min-height: 155px;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 22px;
    color: #718096;
    text-align: center;
    font-size: 12px;
}

.sale-reminders__state > i {
    color: #9aa8bb;
    font-size: 26px;
}

.sale-reminders__state strong {
    color: #263650;
    font-size: 14px;
}

.sale-reminders__state--error {
    color: #a33b3b;
}

.sale-reminders__state--error button {
    padding: 6px 12px;
    border: 0;
    border-radius: 8px;
    color: #fff;
    background: #b64040;
}

.sale-reminders__spinner {
    width: 22px;
    height: 22px;
    border: 2px solid #dce5f4;
    border-top-color: #2457d6;
    border-radius: 50%;
    animation: reminder-spin .7s linear infinite;
}

.sale-reminders__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 14px;
    border-top: 1px solid #edf0f5;
    color: #8290a4;
    font-size: 10px;
}

.sale-reminders__footer span {
    display: flex;
    align-items: center;
    gap: 6px;
}

.sale-reminders__footer span i {
    color: #2f9b72;
}

.sale-reminders__footer button {
    color: #53647d;
    background: #f0f3f8;
}

.reminders-panel-enter-active, .reminders-panel-leave-active {
    transition: opacity .18s ease, transform .18s ease;
    transform-origin: bottom right;
}

.reminders-panel-enter-from, .reminders-panel-leave-to {
    opacity: 0;
    transform: translateY(10px) scale(.97);
}

@keyframes reminder-attention {
    0%, 100% {
        transform: translateY(0);
        box-shadow: 0 10px 32px rgba(23, 59, 145, .28);
    }
    50% {
        transform: translateY(-3px);
        box-shadow: 0 13px 38px rgba(255, 116, 45, .4);
    }
}

@keyframes reminder-spin {
    to {
        transform: rotate(360deg);
    }
}

@media (max-width: 575px) {
    .sale-reminders {
        right: 12px;
        bottom: 12px;
    }

    .sale-reminders__launcher {
        min-height: 50px;
    }

    .sale-reminders__panel {
        bottom: 62px;
        max-height: calc(100vh - 95px);
    }
}

.sale-reminders--open .sale-reminders__panel {
    color: #17233b;
}

@media (prefers-color-scheme: dark) {
    .sale-reminders__panel {
        border-color: #303b50;
        background: #172033;
        color: #e7edf7;
    }

    .sale-reminders__section + .sale-reminders__section {
        border-top-color: #303b50;
    }

    .sale-reminders__section-heading strong {
        color: #dce5f3;
    }

    .sale-reminders__section-heading small {
        color: #dce5f3;
        background: #303b50;
    }

    .sale-reminders__list--notes {
        background: #1b2438;
    }

    .sale-reminders__item {
        border-bottom-color: #303b50;
    }

    .sale-reminders__item-copy strong {
        color: #e7edf7;
    }

    .sale-reminders__item--note {
        border-color: #3a3150;
        border-left-color: #a78bda;
        background: #222039;
    }

    .sale-reminders__item--note:hover {
        background: #2b2545;
    }

    .sale-reminders__item--note.is-completed {
        background: #1d302d;
    }

    .sale-reminders__item--note.is-near {
        background: #3a252f;
        border-color: #68404d;
    }

    .sale-reminders__note-body {
        color: #aab5c7 !important;
    }
}

@media (prefers-reduced-motion: reduce) {
    .sale-reminders__launcher.is-urgent {
        animation: none;
    }

    *, *::before, *::after {
        transition-duration: .01ms !important;
    }
}


.sale-reminders__footer--tabs {
    gap: 8px;
    padding: 9px 10px;
}

.sale-reminders__tabs {
    display: grid;
    flex: 1;
    grid-template-columns: 1fr 1fr;
    gap: 5px;
}

.sale-reminders__tabs button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-width: 0;
    padding: 9px 7px;
    border: 1px solid transparent;
    border-radius: 11px;
    color: #78869b;
    background: transparent;
    font-size: 10px;
    font-weight: 750;
    transition: .18s ease;
}

.sale-reminders__tabs button span {
    display: grid;
    place-items: center;
    min-width: 18px;
    height: 18px;
    padding: 0 4px;
    border-radius: 99px;
    color: #68778e;
    background: #e9edf4;
    font-size: 9px;
}

.sale-reminders__tabs button.is-active {
    border-color: #dce6fb;
    color: #2457d6;
    background: #edf3ff;
}

.sale-reminders__tabs button.is-active span {
    color: #fff;
    background: #2457d6;
}

.sale-reminders__footer .sale-reminders__refresh {
    display: grid;
    flex: 0 0 32px;
    place-items: center;
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 9px;
    color: #53647d;
    background: #f0f3f8;
}

.sale-reminders__date--archived {
    color: #a45a32;
    background: #fff0e8;
}

.sale-reminders__item--archived {
    margin: 4px 0;
    padding-inline: 8px;
    border: 1px solid #f4e3d8;
    border-radius: 12px;
    background: #fffaf7;
}

.sale-reminders__item--archived:hover {
    background: #fff2e9;
}

.sale-reminders__tag--overdue {
    color: #a64c32;
    background: #ffe8de;
}

@media (prefers-color-scheme: dark) {
    .sale-reminders__tabs button {
        color: #aab6c9;
    }

    .sale-reminders__tabs button span {
        color: #dce5f3;
        background: #303b50;
    }

    .sale-reminders__tabs button.is-active {
        color: #a9c2ff;
        border-color: #354c78;
        background: #243554;
    }

    .sale-reminders__tabs button.is-active span {
        color: #fff;
        background: #3568d8;
    }

    .sale-reminders__footer .sale-reminders__refresh {
        color: #dce5f3;
        background: #303b50;
    }

    .sale-reminders__item--archived {
        border-color: #594235;
        background: #2e2827;
    }

    .sale-reminders__item--archived:hover {
        background: #3a302c;
    }

    .sale-reminders__date--archived {
        color: #ffc09e;
        background: #49342d;
    }

    .sale-reminders__tag--overdue {
        color: #ffc09e;
        background: #56382f;
    }
}

/* Просмотр заметки — модальное окно только для чтения */
.sale-reminders__modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1090;
    display: grid;
    place-items: center;
    padding: 20px;
    background: rgba(12, 20, 36, .58);
    backdrop-filter: blur(4px);
}

.sale-reminders__modal {
    width: min(480px, 100%);
    max-height: min(620px, calc(100vh - 40px));
    overflow: auto;
    border: 1px solid #e5e9f2;
    border-radius: 20px;
    color: #17233b;
    background: #fff;
    box-shadow: 0 24px 80px rgba(8, 18, 38, .28);
}

.sale-reminders__modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 18px 20px;
    border-bottom: 1px solid #edf0f5;
}

.sale-reminders__modal-heading {
    display: flex;
    align-items: center;
    gap: 12px;
}

.sale-reminders__modal-icon {
    display: grid;
    place-items: center;
    width: 42px;
    height: 42px;
    border-radius: 13px;
    color: #7651bd;
    background: #f1eaff;
    font-size: 17px;
}

.sale-reminders__modal-heading div {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.sale-reminders__modal-heading strong {
    font-size: 14px;
}

.sale-reminders__modal-heading small {
    color: #8792a5;
    font-size: 11px;
}

.sale-reminders__modal-close {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    border: 0;
    border-radius: 10px;
    color: #64748b;
    background: #f1f3f7;
}

.sale-reminders__modal-content {
    padding: 22px 20px;
}

.sale-reminders__modal-content h3 {
    margin: 0 0 13px;
    color: #17233b;
    font-size: 19px;
    font-weight: 750;
    line-height: 1.35;
    overflow-wrap: anywhere;
}

.sale-reminders__modal-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 18px;
}

.sale-reminders__modal-pending {
    color: #8993a3;
    font-size: 10px;
    font-weight: 700;
}

.sale-reminders__modal-body {
    min-height: 64px;
    color: #46536a;
    font-size: 13px;
    line-height: 1.65;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.sale-reminders__modal-related {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-top: 18px;
    padding-top: 14px;
    border-top: 1px solid #edf0f5;
    color: #718096;
    font-size: 11px;
}

.sale-reminders__modal-footer {
    display: flex;
    justify-content: flex-end;
    padding: 0 20px 18px;
}

.sale-reminders__modal-footer button {
    padding: 9px 16px;
    border: 0;
    border-radius: 10px;
    color: #fff;
    background: #2457d6;
    font-size: 12px;
    font-weight: 700;
}

.note-view-enter-active, .note-view-leave-active {
    transition: opacity .18s ease;
}

.note-view-enter-active .sale-reminders__modal,
.note-view-leave-active .sale-reminders__modal {
    transition: transform .18s ease;
}

.note-view-enter-from, .note-view-leave-to {
    opacity: 0;
}

.note-view-enter-from .sale-reminders__modal,
.note-view-leave-to .sale-reminders__modal {
    transform: translateY(8px) scale(.98);
}

@media (prefers-color-scheme: dark) {
    .sale-reminders__modal {
        border-color: #303b50;
        color: #e7edf7;
        background: #172033;
    }

    .sale-reminders__modal-header, .sale-reminders__modal-related {
        border-color: #303b50;
    }

    .sale-reminders__modal-content h3 {
        color: #e7edf7;
    }

    .sale-reminders__modal-body {
        color: #c1ccdc;
    }

    .sale-reminders__modal-close {
        color: #dce5f3;
        background: #303b50;
    }
}

/* Стабильные вкладки «Актуальные / Архив» */
.sale-reminders__footer--tabs {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 12px;
}

.sale-reminders__tabs {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    flex: 1 1 auto;
    min-width: 0;
    gap: 8px;
}

.sale-reminders__tabs button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;

    width: 100%;
    min-width: 0;
    height: 42px;
    min-height: 42px;
    padding: 0 10px;

    border: 1px solid #e1e7f0;
    border-radius: 11px;

    color: #64748b;
    background: #f8faff;

    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;

    transition: background-color .18s ease, border-color .18s ease, color .18s ease;
}

.sale-reminders__tabs button i {
    flex-shrink: 0;
}

.sale-reminders__tabs button span {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;

    min-width: 20px;
    height: 20px;
    padding: 0 5px;

    border-radius: 20px;
    font-size: 10px;
}

.sale-reminders__tabs button.is-active {
    color: #2457d6;
    border-color: #cbdcff;
    background: #edf3ff;
}

.sale-reminders__tabs button.is-active span {
    color: #fff;
    background: #2457d6;
}

/* Кнопка обновления остаётся компактной */
.sale-reminders__footer .sale-reminders__refresh {
    display: grid;
    flex: 0 0 36px;
    width: 36px;
    height: 36px;
    min-height: 36px;
    padding: 0;
}

/* Тёмная тема */
@media (prefers-color-scheme: dark) {
    .sale-reminders__tabs button {
        color: #aab6c9;
        border-color: #354158;
        background: #202b40;
    }

    .sale-reminders__tabs button.is-active {
        color: #a9c2ff;
        border-color: #46649e;
        background: #293d60;
    }

    .sale-reminders__tabs button span {
        color: #dce5f3;
        background: #303b50;
    }

    .sale-reminders__tabs button.is-active span {
        color: #fff;
        background: #3568d8;
    }
}
</style>
