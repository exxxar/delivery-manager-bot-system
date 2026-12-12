<template>
    <section class="delivery-planning" :class="{ 'is-dark': isDark }">
        <PlannerHeader :vm="plannerVm" />
        <PlannerToolbar :vm="plannerVm" />
        <div v-if="salesStore.planningLoading || notesStore.loading" class="dp-loading dp-loading--inline">
            <span class="dp-spinner"></span> Обновляем сводку…
        </div>

        <PlannerCalendar v-if="activeView === 'calendar'" :vm="plannerVm" />
        <PlannerDateGroups v-else-if="activeView === 'date'" :vm="plannerVm" />
        <PlannerAgentGroups v-else :vm="plannerVm" />
        <PlannerDayModal :vm="plannerVm" />
        <PlannerAuxModals :vm="plannerVm" />
    </section>
</template>

<script>
import PlannerHeader from '../Components/Sales/Planner/PlannerHeader.vue'
import PlannerToolbar from '../Components/Sales/Planner/PlannerToolbar.vue'
import PlannerCalendar from '../Components/Sales/Planner/PlannerCalendar.vue'
import PlannerDateGroups from '../Components/Sales/Planner/PlannerDateGroups.vue'
import PlannerAgentGroups from '../Components/Sales/Planner/PlannerAgentGroups.vue'
import PlannerDayModal from '../Components/Sales/Planner/PlannerDayModal.vue'
import PlannerAuxModals from '../Components/Sales/Planner/PlannerAuxModals.vue'
import {useSalesStore} from '@/stores/sales'
import {usePersonalCalendarNotesStore} from '@/stores/personalCalendarNotes'

const pad = value => String(value).padStart(2, '0')
const toYmd = date => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
const parseYmd = value => {
    const [year, month, day] = String(value).slice(0, 10).split('-').map(Number)
    return new Date(year, month - 1, day)
}

export default {
    name: 'DeliveryPlanning',
    components: {PlannerHeader, PlannerToolbar, PlannerCalendar, PlannerDateGroups, PlannerAgentGroups, PlannerDayModal, PlannerAuxModals},
    emits: ['open-sale-comments'],
    data() {
        const now = new Date()
        return {
            salesStore: useSalesStore(),
            notesStore: usePersonalCalendarNotesStore(),
            currentMonth: new Date(now.getFullYear(), now.getMonth(), 1),
            activeView: 'calendar',
            planningMode: 'planned', // planned | actual
            includeUnfinishedSales: false,
            selectedDaySalesMode: 'all',
            selectedDayDisplayMode: 'table',
            selectedDate: null,
            selectedDayData: null,
            selectedDayLoading: false,
            selectedDayRequestToken: 0,
            selectedAgentId: null,
            selectedAgentData: null,
            selectedAgentLoading: false,
            selectedAgentRequestToken: 0,
            activeCalendarAgentId: null,
            activeCalendarAgentName: '',
            agentCalendarSummary: null,
            agentCalendarLoading: false,
            agentCalendarRequestToken: 0,
            loadToken: 0,
            selectedSaleId: null,
            saleCardModalOpen: false,
            focusedSale: null,
            targetSaleId: null,
            targetSaleDate: null,
            routeNavigationInProgress: false,
            noteModalOpen: false,
            saleFormOpen: false,
            editingSale: null,
            saleFormPrefill: null,
            saleToDelete: null,
            deletingSale: false,
            isDark: false,
            themeObserver: null,
            weekDays: ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'],
            saleStatuses: {
                pending: 'Ожидание', planned: 'Планируется', assigned: 'Взят в работу',
                delivered: 'Доставляется', completed: 'Завершено', rejected: 'Отклонено'
            },
            noteForm: this.emptyNoteForm(),
        }
    },
    computed: {
        plannerVm() {
            return this
        },
        monthLabel() {
            return new Intl.DateTimeFormat('ru-RU', {month: 'long', year: 'numeric'}).format(this.currentMonth)
                .replace(/^./, char => char.toUpperCase())
        },
        rangeStart() {
            const first = new Date(this.currentMonth.getFullYear(), this.currentMonth.getMonth(), 1)
            const weekday = (first.getDay() + 6) % 7
            first.setDate(first.getDate() - weekday)
            return first
        },
        rangeEnd() {
            const last = new Date(this.currentMonth.getFullYear(), this.currentMonth.getMonth() + 1, 0)
            const weekday = (last.getDay() + 6) % 7
            last.setDate(last.getDate() + (6 - weekday))
            return last
        },
        calendarDays() {
            const days = []
            const cursor = new Date(this.rangeStart)
            const today = toYmd(new Date())
            while (cursor <= this.rangeEnd) {
                const date = toYmd(cursor)
                const overdue = this.overdueForDate(date)
                days.push({
                    date,
                    dayNumber: cursor.getDate(),
                    inMonth: cursor.getMonth() === this.currentMonth.getMonth(),
                    isToday: date === today,
                    salesCount: this.salesCountForDate(date),
                    overdueWarningCount: overdue.warning,
                    overdueCriticalCount: overdue.critical,
                    overdueLevel: overdue.critical > 0 ? 'critical' : overdue.warning > 0 ? 'warning' : null,
                    notes: this.notesForDate(date),
                })
                cursor.setDate(cursor.getDate() + 1)
            }
            return days
        },
        selectedDaySales() {
            return this.selectedDayData?.data || []
        },
        // Фильтрация выполняется на backend: здесь показываем весь полученный набор.
        selectedDaySalesFiltered() {
            return this.selectedDaySales
        },
        selectedAgentSales() {
            return this.selectedAgentData?.data || []
        },
        calendarSummary() {
            return this.activeCalendarAgentId !== null
                ? (this.agentCalendarSummary || {total: 0, by_date: {}, overdue_by_date: {}})
                : (this.salesStore.planningSummary || {total: 0, by_date: {}, overdue_by_date: {}})
        },
        planningTotal() {
            return Number(this.calendarSummary?.total || 0)
        },
        selectedDayNotes() {
            return this.selectedDate ? this.notesForDate(this.selectedDate) : []
        },
        completedNotesCount() {
            return this.notesStore.items.filter(note => note.is_completed).length
        },
        urgentNotesCount() {
            return this.notesStore.items.filter(note => note.priority === 'urgent' && !note.is_completed).length
        },
        dateGroups() {
            const groups = new Map()
            const summary = this.calendarSummary?.by_date || {}
            Object.entries(summary).forEach(([date, count]) => {
                groups.set(date, Number(count || 0))
            })
            // Показываем также даты, где есть только личные заметки.
            for (const note of this.notesStore.items) {
                const date = String(note.note_date || '').slice(0, 10)
                if (date && !groups.has(date)) groups.set(date, 0)
            }
            return [...groups.entries()]
                .sort((a, b) => a[0].localeCompare(b[0]))
                .map(([date, count]) => ({date, count}))
        },
        agentGroups() {
            return this.salesStore.planningData?.by_agent || []
        },
    },
    watch: {
        currentMonth: {
            deep: false,
            handler() {
                if (!this.routeNavigationInProgress) this.handleScopeChange()
            }
        },
        planningMode() {
            if (!this.routeNavigationInProgress) this.handleScopeChange()
        },
        includeUnfinishedSales() {
            if (!this.routeNavigationInProgress) this.handleScopeChange()
        },
        '$route.query.sale_id'() {
            this.openSaleFromRoute()
        },
        '$route.query.note_id'() {
            this.openSaleFromRoute()
        }
    },
    mounted() {
        this.isDark = document.documentElement.getAttribute('data-theme') === 'dark'
        this.openSaleFromRoute()
        this.themeObserver = new MutationObserver(() => {
            this.isDark = document.documentElement.getAttribute('data-theme') === 'dark'
        })
        this.themeObserver.observe(document.documentElement, {attributes: true, attributeFilter: ['data-theme']})
    },
    beforeUnmount() {
        this.themeObserver?.disconnect()
    },
    methods: {
        toYmd(date) {
            return toYmd(date)
        },
        emptyNoteForm() {
            return {id: null, note_date: toYmd(new Date()), title: '', body: '', priority: 'normal', sale_id: null}
        },
        async openSaleFromRoute() {
            // Переход из напоминания к личной заметке.
            const rawNoteId = this.$route?.query?.note_id
            if (rawNoteId) {
                await this.openNoteFromRoute()
                return
            }

            const rawId = this.$route?.query?.sale_id
            const rawDate = this.$route?.query?.sale_date

            if (!rawId) {
                this.targetSaleId = null
                this.targetSaleDate = null
                await this.loadData()
                return
            }

            const saleId = Number(rawId)
            const saleDate = String(rawDate || '').slice(0, 10)

            // Для перехода из напоминания нужны ID сделки и actual_delivery_date.
            if (!Number.isInteger(saleId) || saleId <= 0 || !/^\d{4}-\d{2}-\d{2}$/.test(saleDate)) {
                console.warn('Некорректные параметры перехода к сделке:', {sale_id: rawId, sale_date: rawDate})
                await this.loadData()
                return
            }

            this.targetSaleId = saleId
            this.targetSaleDate = saleDate

            const targetDate = parseYmd(saleDate)
            const targetMonth = new Date(targetDate.getFullYear(), targetDate.getMonth(), 1)

            this.routeNavigationInProgress = true
            if (targetMonth.getTime() !== this.currentMonth.getTime()) {
                this.currentMonth = targetMonth
            }
            this.activeView = 'calendar'
            this.planningMode = 'planned'
            await this.$nextTick()
            this.routeNavigationInProgress = false

            await this.loadData()
            await this.openDay(saleDate)

            // Если за день больше одной страницы, дочитываем страницы до нужной сделки.
            while (
                !this.selectedDaySales.some(sale => Number(sale.id) === saleId) &&
                this.selectedDayData &&
                this.selectedDayData.current_page < this.selectedDayData.last_page
                ) {
                const previousPage = this.selectedDayData.current_page
                await this.loadDayPage(previousPage + 1)
                if (this.selectedDayData?.current_page <= previousPage) break
            }

            const targetSale = this.selectedDaySales.find(sale => Number(sale.id) === saleId)
            if (targetSale) {
                this.focusedSale = targetSale
                this.saleCardModalOpen = true
            } else {
                console.warn(`Сделка #${saleId} не найдена в планировщике за ${saleDate}`)
            }

            await this.$nextTick()
            const targetElement = this.$el.querySelector(`[data-sale-id="${saleId}"]`)
            targetElement?.scrollIntoView?.({behavior: 'smooth', block: 'center'})
        },
        async openNoteFromRoute() {
            const rawId = this.$route?.query?.note_id
            const rawDate = String(this.$route?.query?.note_date || '').slice(0, 10)
            const noteId = Number(rawId)

            if (!Number.isInteger(noteId) || noteId <= 0 || !/^\\d{4}-\\d{2}-\\d{2}$/.test(rawDate)) {
                console.warn('Некорректные параметры перехода к заметке:', {
                    note_id: rawId,
                    note_date: rawDate,
                })
                await this.loadData()
                return
            }

            const targetDate = parseYmd(rawDate)
            const targetMonth = new Date(targetDate.getFullYear(), targetDate.getMonth(), 1)

            this.routeNavigationInProgress = true
            if (targetMonth.getTime() !== this.currentMonth.getTime()) {
                this.currentMonth = targetMonth
            }
            this.activeView = 'calendar'
            await this.$nextTick()
            this.routeNavigationInProgress = false

            // Загружаем заметки месяца, затем открываем нужный день и саму заметку.
            await this.loadData()
            await this.openDay(rawDate)

            const note = this.notesStore.items.find(item => Number(item.id) === noteId)
            if (note) {
                this.editNote(note)
            } else {
                console.warn(`Заметка #${noteId} не найдена за ${rawDate}`)
            }
        },
        closeSaleCardModal() {
            this.saleCardModalOpen = false
            this.focusedSale = null
        },
        async loadData() {
            const token = ++this.loadToken
            const from = toYmd(this.rangeStart)
            const to = toYmd(this.rangeEnd)

            try {
                await Promise.all([
                    this.salesStore.fetchPlanning(from, to, this.planningMode, this.includeUnfinishedSales),
                    this.notesStore.fetch(from, to),
                ])
                if (this.activeCalendarAgentId !== null) {
                    await this.loadAgentCalendarSummary()
                } else {
                    this.agentCalendarSummary = null
                }
            } catch (error) {
                console.error('Не удалось обновить планировщик:', error)
            }

            // Не выполняем действия по завершении устаревшей загрузки.
            if (token !== this.loadToken) return
        },
        handleScopeChange() {
            this.selectedDate = null
            this.selectedDayData = null
            this.selectedAgentId = null
            this.selectedAgentData = null
            this.salesStore.clearPlanningCache?.()
            this.loadData()
        },
        salesCountForDate(date) {
            return Number(this.calendarSummary?.by_date?.[date] || 0)
        },
        overdueForDate(date) {
            const item = this.calendarSummary?.overdue_by_date?.[date] || {}
            return {
                warning: Number(item.warning || 0),
                critical: Number(item.critical || 0),
            }
        },
        async openDay(date) {
            this.selectedDate = date
            this.selectedDayData = null
            await this.loadDayPage(1)
        },
        async setSelectedDaySalesMode(mode) {
            if (!['planned', 'all'].includes(mode) || mode === this.selectedDaySalesMode) return
            this.selectedDaySalesMode = mode
            this.selectedDayData = null
            await this.loadDayPage(1)
        },
        async loadDayPage(page = 1) {
            if (!this.selectedDate) return

            const date = this.selectedDate
            const mode = this.planningMode
            const from = toYmd(this.rangeStart)
            const to = toYmd(this.rangeEnd)
            const token = ++this.selectedDayRequestToken

            this.selectedDayLoading = true
            try {
                const result = this.activeCalendarAgentId !== null
                    ? await this.salesStore.fetchPlanningAgentCalendar(
                        this.activeCalendarAgentId, from, to, mode, 'day', date, page, 25,
                        false, this.selectedDaySalesMode === 'all'
                    )
                    : await this.salesStore.fetchPlanningDay(
                        date, from, to, mode, page, 25, false,
                        false, this.selectedDaySalesMode === 'all'
                    )

                if (token !== this.selectedDayRequestToken ||
                    date !== this.selectedDate ||
                    mode !== this.planningMode) return

                const previous = page > 1 ? (this.selectedDayData?.data || []) : []
                this.selectedDayData = {
                    ...result,
                    data: [...previous, ...(result.data || [])],
                }
            } catch (error) {
                console.error('Не удалось загрузить доставки за день:', error)
            } finally {
                if (token === this.selectedDayRequestToken) {
                    this.selectedDayLoading = false
                }
            }
        },
        async showAgentOnCalendar(agent) {
            const agentId = Number(agent.agent_id ?? 0)
            if (this.activeCalendarAgentId === agentId) {
                this.clearAgentCalendarFilter()
                return
            }

            this.activeCalendarAgentId = agentId
            this.activeCalendarAgentName = agent.agent_name || 'Без администратора'
            this.activeView = 'calendar'
            this.selectedDate = null
            this.selectedDayData = null
            this.agentCalendarSummary = null
            await this.loadAgentCalendarSummary()
        },
        async clearAgentCalendarFilter() {
            this.activeCalendarAgentId = null
            this.activeCalendarAgentName = ''
            this.agentCalendarSummary = null
            this.selectedDate = null
            this.selectedDayData = null
            await this.loadData()
        },
        async loadAgentCalendarSummary() {
            if (this.activeCalendarAgentId === null) return

            const token = ++this.agentCalendarRequestToken
            const from = toYmd(this.rangeStart)
            const to = toYmd(this.rangeEnd)
            this.agentCalendarLoading = true
            try {
                const result = await this.salesStore.fetchPlanningAgentCalendar(
                    this.activeCalendarAgentId, from, to, this.planningMode, 'summary', null, 1, 25,
                    this.includeUnfinishedSales
                )
                if (token === this.agentCalendarRequestToken && this.activeCalendarAgentId !== null) {
                    this.agentCalendarSummary = result
                }
            } catch (error) {
                console.error('Не удалось загрузить календарь администратора:', error)
                if (token === this.agentCalendarRequestToken) this.agentCalendarSummary = {
                    total: 0,
                    by_date: {},
                    overdue_by_date: {}
                }
            } finally {
                if (token === this.agentCalendarRequestToken) this.agentCalendarLoading = false
            }
        },
        async openAgent(agent) {
            const agentId = Number(agent.agent_id ?? 0)
            if (this.selectedAgentId === agentId) {
                this.selectedAgentId = null
                this.selectedAgentData = null
                return
            }

            this.selectedAgentId = agentId
            this.selectedAgentData = null
            await this.loadAgentPage(1)
        },
        async loadAgentPage(page = 1) {
            if (this.selectedAgentId === null) return

            const agentId = this.selectedAgentId
            const mode = this.planningMode
            const from = toYmd(this.rangeStart)
            const to = toYmd(this.rangeEnd)
            const token = ++this.selectedAgentRequestToken

            this.selectedAgentLoading = true
            try {
                const result = await this.salesStore.fetchPlanningAgent(
                    agentId, from, to, mode, page, 25, false, this.includeUnfinishedSales
                )

                if (token !== this.selectedAgentRequestToken ||
                    agentId !== this.selectedAgentId ||
                    mode !== this.planningMode) return

                const previous = page > 1 ? (this.selectedAgentData?.data || []) : []
                this.selectedAgentData = {
                    ...result,
                    data: [...previous, ...(result.data || [])],
                }
            } catch (error) {
                console.error('Не удалось загрузить сделки администратора:', error)
            } finally {
                if (token === this.selectedAgentRequestToken) {
                    this.selectedAgentLoading = false
                }
            }
        },
        setPlanningMode(mode) {
            if (this.planningMode === mode) return
            this.planningMode = mode
        },
        // Оба режима календаря группируются по одному полю.
        saleDate(sale) {
            return sale?.actual_delivery_date
        },
        notesForDate(date) {
            return this.notesStore.items.filter(note => String(note.note_date).slice(0, 10) === date)
        },
        changeMonth(delta) {
            this.currentMonth = new Date(this.currentMonth.getFullYear(), this.currentMonth.getMonth() + delta, 1)
        },
        goToday() {
            const now = new Date()
            const today = toYmd(now)
            const targetMonth = new Date(now.getFullYear(), now.getMonth(), 1)
            const sameMonth = this.currentMonth.getFullYear() === targetMonth.getFullYear()
                && this.currentMonth.getMonth() === targetMonth.getMonth()

            if (sameMonth) {
                this.openDay(today)
                return
            }

            this.currentMonth = targetMonth
            this.$nextTick(() => this.openDay(today))
        },
        openNewNote() {
            this.noteForm = this.emptyNoteForm()
            this.noteForm.note_date = this.selectedDate || toYmd(new Date())
            this.noteModalOpen = true
        },
        editNote(note) {
            this.noteForm = {
                id: note.id,
                note_date: String(note.note_date).slice(0, 10),
                title: note.title,
                body: note.body || '',
                priority: note.priority,
                sale_id: note.sale_id || null,
            }
            this.noteModalOpen = true
        },
        async saveNote() {
            const payload = {
                note_date: this.noteForm.note_date,
                title: this.noteForm.title,
                body: this.noteForm.body || null,
                priority: this.noteForm.priority,
                sale_id: this.noteForm.sale_id || null,
            }
            if (this.noteForm.id) await this.notesStore.update(this.noteForm.id, payload)
            else await this.notesStore.create(payload)
            this.noteModalOpen = false
            if (this.noteForm.note_date.slice(0, 7) !== toYmd(this.currentMonth).slice(0, 7)) {
                const date = parseYmd(this.noteForm.note_date)
                this.currentMonth = new Date(date.getFullYear(), date.getMonth(), 1)
            } else {
                const from = toYmd(this.rangeStart)
                const to = toYmd(this.rangeEnd)
                await this.notesStore.fetch(from, to)
            }
        },
        async toggleNote(note) {
            await this.notesStore.setCompleted(note, !note.is_completed)
        },
        async deleteNote(note) {
            if (!window.confirm(`Удалить заметку «${note.title}»?`)) return
            await this.notesStore.remove(note.id)
        },
        requestSaleDelete(sale) {
            if (!sale?.id || this.deletingSale) return
            this.saleToDelete = sale
        },
        cancelSaleDelete() {
            if (this.deletingSale) return
            this.saleToDelete = null
        },
        async confirmSaleDelete() {
            if (!this.saleToDelete?.id || this.deletingSale) return

            const sale = this.saleToDelete
            const saleId = Number(sale.id)
            this.deletingSale = true

            try {
                await this.salesStore.deleteSale(saleId)

                // Закрываем открытые окна этой сделки.
                if (Number(this.focusedSale?.id) === saleId) this.closeSaleCardModal()
                if (Number(this.editingSale?.id) === saleId) {
                    this.saleFormOpen = false
                    this.editingSale = null
                }

                this.saleToDelete = null

                // Перезагружаем сводку и открытые списки, чтобы обновились счётчики и пагинация.
                this.salesStore.clearPlanningCache?.()
                await this.loadData()

                if (this.selectedDate) {
                    this.selectedDayData = null
                    await this.loadDayPage(1)
                }

                if (this.selectedAgentId !== null) {
                    this.selectedAgentData = null
                    await this.loadAgentPage(1)
                }
            } catch (error) {
                console.error('Не удалось удалить сделку:', error)
                window.alert(error?.response?.data?.message || 'Не удалось удалить сделку. Попробуйте ещё раз.')
            } finally {
                this.deletingSale = false
            }
        },
        openNewSale() {
            this.editingSale = null
            this.saleFormPrefill = {
                actual_delivery_date: this.selectedDate || toYmd(new Date()),
                status: 'planned',
            }
            this.saleFormOpen = true
        },
        editSale(sale) {
            this.editingSale = sale
            this.saleFormPrefill = null
            this.saleFormOpen = true
        },
        async onSaleSaved() {
            this.saleFormOpen = false
            this.editingSale = null
            this.salesStore.clearPlanningCache?.()
            await this.loadData()
            if (this.selectedDate) {
                this.selectedDayData = null
                await this.loadDayPage(1)
            }
        },
        formatDate(value) {
            if (!value) return 'Дата не указана'
            return new Intl.DateTimeFormat('ru-RU', {
                day: 'numeric',
                month: 'long',
                year: 'numeric'
            }).format(parseYmd(value))
        },
        formatLongDate(value) {
            return new Intl.DateTimeFormat('ru-RU', {
                weekday: 'long',
                day: 'numeric',
                month: 'long',
                year: 'numeric'
            }).format(parseYmd(value))
                .replace(/^./, char => char.toUpperCase())
        },
        formatWeekday(value) {
            return new Intl.DateTimeFormat('ru-RU', {weekday: 'long'}).format(parseYmd(value))
        },
        formatDayNumber(value) {
            return new Intl.DateTimeFormat('ru-RU', {day: 'numeric', month: 'long'}).format(parseYmd(value))
        },
        priorityLabel(priority) {
            return ({normal: 'Обычная', important: 'Важная', urgent: 'Срочная'})[priority] || 'Обычная'
        },
    }
}
</script>

<style>
.delivery-planning {
    --dp-bg: #f5f7fb;
    --dp-surface: #fff;
    --dp-surface-soft: #f8faff;
    --dp-text: #17233b;
    --dp-muted: #78859a;
    --dp-border: #e5eaf2;
    --dp-blue: #2457d6;
    --dp-blue-dark: #173b91;
    --dp-shadow: 0 10px 32px rgba(24, 42, 75, .07);
    color: var(--dp-text);
    padding: 4px 0 30px;
}

.delivery-planning.is-dark {
    --dp-bg: #111827;
    --dp-surface: #1b2535;
    --dp-surface-soft: #202d40;
    --dp-text: #edf2fb;
    --dp-muted: #a4b0c2;
    --dp-border: #344257;
    --dp-blue: #6d91ff;
    --dp-blue-dark: #5278e8;
    --dp-shadow: 0 12px 34px rgba(0, 0, 0, .22);
}

.dp-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    padding: 22px 24px;
    margin-bottom: 18px;
    border: 1px solid var(--dp-border);
    border-radius: 20px;
    background: var(--dp-surface);
    box-shadow: var(--dp-shadow);
}

.dp-heading {
    display: flex;
    align-items: center;
    gap: 15px;
    min-width: 0;
}

.dp-heading__icon {
    display: grid;
    place-items: center;
    flex: 0 0 54px;
    width: 54px;
    height: 54px;
    border-radius: 16px;
    color: #fff;
    background: linear-gradient(145deg, #3470ed, #173b91);
    font-size: 22px;
}

.dp-eyebrow {
    display: block;
    margin-bottom: 4px;
    color: var(--dp-blue);
    font-size: 10px;
    font-weight: 850;
    letter-spacing: .11em;
    text-transform: uppercase;
}

.dp-heading h1 {
    margin: 0;
    color: var(--dp-text);
    font-size: 24px;
    font-weight: 850;
    letter-spacing: -.035em;
}

.dp-heading p {
    margin: 5px 0 0;
    color: var(--dp-muted);
    font-size: 12px;
}

.dp-header__actions {
    display: flex;
    align-items: center;
    gap: 9px;
}

.dp-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 15px;
    border: 1px solid transparent;
    border-radius: 11px;
    font-size: 12px;
    font-weight: 750;
    transition: .18s ease;
}

.dp-btn--primary {
    color: #fff;
    background: var(--dp-blue);
    border-color: var(--dp-blue);
}

.dp-btn--primary:hover {
    color: #fff;
    background: var(--dp-blue-dark);
    border-color: var(--dp-blue-dark);
    transform: translateY(-1px);
}

.dp-btn--light {
    color: var(--dp-text);
    background: var(--dp-surface);
    border-color: var(--dp-border);
}

.dp-btn--light:hover {
    border-color: var(--dp-blue);
    color: var(--dp-blue);
}

.dp-btn--small {
    min-height: 34px;
    padding: 0 11px;
    font-size: 11px;
}

.dp-summary {
    display: grid;
    grid-template-columns:repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 18px;
}

.dp-stat {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 76px;
    padding: 14px 16px;
    border: 1px solid var(--dp-border);
    border-radius: 15px;
    background: var(--dp-surface);
}

.dp-stat__icon {
    display: grid;
    place-items: center;
    flex: 0 0 39px;
    width: 39px;
    height: 39px;
    border-radius: 12px;
    font-size: 15px;
}

.dp-stat__icon--blue {
    color: #2457d6;
    background: #eaf0ff;
}

.dp-stat__icon--violet {
    color: #7651c8;
    background: #f0eaff;
}

.dp-stat__icon--green {
    color: #18875c;
    background: #e6f7ef;
}

.dp-stat__icon--orange {
    color: #b96b16;
    background: #fff2df;
}

.dp-stat strong, .dp-stat small {
    display: block;
}

.dp-stat strong {
    color: var(--dp-text);
    font-size: 20px;
    font-weight: 850;
    line-height: 1.1;
}

.dp-stat small {
    margin-top: 4px;
    color: var(--dp-muted);
    font-size: 10px;
}

.dp-toolbar {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    margin-bottom: 13px;
}

.dp-tabs {
    display: flex;
    gap: 4px;
    padding: 4px;
    border: 1px solid var(--dp-border);
    border-radius: 13px;
    background: var(--dp-surface);
}

.dp-tabs button {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 38px;
    padding: 0 14px;
    border: 0;
    border-radius: 9px;
    color: var(--dp-muted);
    background: transparent;
    font-size: 11px;
    font-weight: 750;
}

.dp-tabs button.active {
    color: #fff;
    background: var(--dp-blue);
    box-shadow: 0 4px 10px rgba(36, 87, 214, .18);
}

.dp-mode-switch {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 4px;
    border: 1px solid var(--dp-border);
    border-radius: 13px;
    background: var(--dp-surface);
}

.dp-mode-switch button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 13px;
    border: 0;
    border-radius: 9px;
    color: var(--dp-muted);
    background: transparent;
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
    transition: .18s ease;
}

.dp-mode-switch button.active {
    color: #fff;
    background: var(--dp-blue);
    box-shadow: 0 4px 10px rgba(36, 87, 214, .18);
}

.dp-mode-switch button:not(.active):hover {
    color: var(--dp-text);
    background: var(--dp-surface-soft);
}

.dp-unfinished-toggle {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 38px;
    padding: 0 12px;
    border: 1px solid var(--dp-border);
    border-radius: 10px;
    color: var(--dp-text);
    background: var(--dp-surface);
    font-size: 10px;
    font-weight: 750;
    cursor: pointer;
    user-select: none;
}

.dp-unfinished-toggle input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
    pointer-events: none;
}

.dp-unfinished-toggle__box {
    display: grid;
    place-items: center;
    flex: 0 0 17px;
    width: 17px;
    height: 17px;
    border: 1px solid var(--dp-border);
    border-radius: 5px;
    color: transparent;
    background: var(--dp-bg);
    font-size: 10px;
    transition: .15s ease;
}

.dp-unfinished-toggle input:checked + .dp-unfinished-toggle__box {
    border-color: var(--dp-blue);
    color: #fff;
    background: var(--dp-blue);
}

.dp-unfinished-toggle input:focus-visible + .dp-unfinished-toggle__box {
    outline: 3px solid rgba(36, 87, 214, .2);
}

.dp-month-nav {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 5px;
    border: 1px solid var(--dp-border);
    border-radius: 12px;
    background: var(--dp-surface);
}

.dp-month-nav strong {
    min-width: 145px;
    color: var(--dp-text);
    text-align: center;
    font-size: 12px;
    font-weight: 800;
}

.dp-month-nav button {
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: 8px;
    color: var(--dp-muted);
    background: var(--dp-surface-soft);
}

.dp-loading {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 10px;
    min-height: 220px;
    color: var(--dp-muted);
    font-size: 13px;
}

.dp-spinner {
    width: 20px;
    height: 20px;
    border: 2px solid var(--dp-border);
    border-top-color: var(--dp-blue);
    border-radius: 50%;
    animation: dp-spin .8s linear infinite;
}

@keyframes dp-spin {
    to {
        transform: rotate(360deg);
    }
}

.dp-calendar {
    overflow: hidden;
    border: 1px solid var(--dp-border);
    border-radius: 17px;
    background: var(--dp-surface);
    box-shadow: var(--dp-shadow);
}

.dp-weekdays, .dp-calendar__grid {
    display: grid;
    grid-template-columns:repeat(7, minmax(0, 1fr));
}

.dp-weekdays {
    background: var(--dp-surface-soft);
    border-bottom: 1px solid var(--dp-border);
}

.dp-weekdays span {
    padding: 12px 8px;
    color: var(--dp-muted);
    text-align: center;
    font-size: 10px;
    font-weight: 850;
    text-transform: uppercase;
}

.dp-day {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    min-width: 0;
    min-height: 122px;
    padding: 9px;
    border: 0;
    border-right: 1px solid var(--dp-border);
    border-bottom: 1px solid var(--dp-border);
    color: var(--dp-text);
    background: var(--dp-surface);
    text-align: left;
    transition: background .15s ease;
}

.dp-day:nth-child(7n) {
    border-right: 0;
}

.dp-day:hover {
    background: var(--dp-surface-soft);
}

.dp-day.is-overdue {
    background: rgba(220, 53, 69, .10);
    border-color: rgba(220, 53, 69, .38);
}
.delivery-planning.is-dark .dp-day.is-overdue {
    background: rgba(220, 53, 69, .16);
    border-color: rgba(255, 99, 112, .42);
}

.dp-day.has-overdue-warning {
    background: #fff8e8;
    box-shadow: inset 0 0 0 2px #e6ad35;
}

.dp-day.has-overdue-critical {
    background: #fff0ef;
    box-shadow: inset 0 0 0 2px #d94b4b;
}

.dp-day.has-overdue-warning:hover {
    background: #fff1cf;
}

.dp-day.has-overdue-critical:hover {
    background: #ffddda;
}

.delivery-planning.is-dark .dp-day.has-overdue-warning {
    background: rgba(230, 173, 53, .13);
    box-shadow: inset 0 0 0 2px #c28b22;
}

.delivery-planning.is-dark .dp-day.has-overdue-critical {
    background: rgba(217, 75, 75, .15);
    box-shadow: inset 0 0 0 2px #c94b4b;
}

.dp-overdue-hint {
    display: block;
    overflow: hidden;
    padding: 3px 5px;
    border-radius: 5px;
    font-size: 8px;
    font-weight: 800;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dp-overdue-hint--warning {
    color: #8a5a08;
    background: #ffedbd;
}

.dp-overdue-hint--critical {
    color: #a12626;
    background: #ffd9d6;
}

.delivery-planning.is-dark .dp-overdue-hint--warning {
    color: #ffd783;
    background: rgba(194, 139, 34, .2);
}

.delivery-planning.is-dark .dp-overdue-hint--critical {
    color: #ffaaa5;
    background: rgba(201, 75, 75, .2);
}

.dp-day.is-outside {
    background: var(--dp-bg);
    color: var(--dp-muted);
    opacity: .58;
}

.dp-day.is-today .dp-day__top b {
    display: grid;
    place-items: center;
    width: 26px;
    height: 26px;
    border-radius: 9px;
    color: #fff;
    background: var(--dp-blue);
}

.dp-day__top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 5px;
    margin-bottom: 8px;
}

.dp-day__top b {
    font-size: 12px;
}

.dp-day__count {
    color: var(--dp-muted);
    font-size: 9px;
    white-space: nowrap;
}

.dp-day__sales {
    display: grid;
    gap: 4px;
}

.dp-delivery-chip {
    overflow: hidden;
    display: block;
    padding: 4px 6px;
    border-radius: 6px;
    color: #2457a9;
    background: #edf3ff;
    font-size: 9px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dp-delivery-chip i {
    margin-right: 4px;
}

.dp-more {
    color: var(--dp-muted);
    font-size: 9px;
}

.dp-day__notes {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-top: auto;
    padding-top: 7px;
}

.dp-note-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #8794a8;
}

.dp-note-dot.priority-important {
    background: #e39a32;
}

.dp-note-dot.priority-urgent {
    background: #df4558;
}

.dp-note-dot.completed {
    opacity: .35;
}

.dp-day__notes small {
    color: var(--dp-muted);
    font-size: 9px;
}

.dp-day__empty {
    margin: auto;
    color: var(--dp-border);
    text-align: center;
    font-size: 15px;
}

.dp-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 17px;
    padding: 12px 15px;
    border-top: 1px solid var(--dp-border);
    color: var(--dp-muted);
    font-size: 10px;
}

.dp-legend span {
    display: flex;
    align-items: center;
    gap: 6px;
}

.dp-legend__dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.dp-legend__dot--delivery {
    background: #5686e8;
}

.dp-legend__dot--normal {
    background: #8794a8;
}

.dp-legend__dot--important {
    background: #e39a32;
}

.dp-legend__dot--urgent {
    background: #df4558;
}

.dp-legend__dot--overdue-warning {
    background: #e6ad35;
}

.dp-legend__dot--overdue-critical {
    background: #d94b4b;
}

.dp-groups {
    display: grid;
    gap: 12px;
}

.dp-group, .dp-agent-group {
    overflow: hidden;
    border: 1px solid var(--dp-border);
    border-radius: 15px;
    background: var(--dp-surface);
    box-shadow: 0 5px 18px rgba(24, 42, 75, .035);
}

.dp-group__heading {
    display: flex;
    align-items: center;
    gap: 15px;
    width: 100%;
    padding: 13px 17px;
    border: 0;
    border-bottom: 1px solid var(--dp-border);
    color: var(--dp-text);
    background: var(--dp-surface-soft);
    text-align: left;
}

.dp-group__date {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 160px;
}

.dp-group__date b {
    font-size: 13px;
}

.dp-group__date span, .dp-group__meta {
    color: var(--dp-muted);
    font-size: 11px;
}

.dp-group__heading > i {
    margin-left: auto;
    color: var(--dp-muted);
    font-size: 11px;
}

.dp-group__sales, .dp-agent-group__sales {
    padding: 4px 16px;
}

.dp-sale-row {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 56px;
    border-bottom: 1px solid var(--dp-border);
}

.dp-sale-row:last-child {
    border-bottom: 0;
}

.dp-sale-row > div {
    display: grid;
    flex: 1;
    min-width: 0;
    gap: 3px;
}

.dp-sale-row strong {
    overflow: hidden;
    color: var(--dp-text);
    font-size: 12px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dp-sale-row small {
    color: var(--dp-muted);
    font-size: 10px;
}

.dp-status {
    padding: 5px 8px;
    border-radius: 7px;
    color: #53637a;
    background: var(--dp-surface-soft);
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

.status-delivered {
    color: #2457a9;
    background: #edf3ff;
}

.status-assigned {
    color: #7651c8;
    background: #f0eaff;
}

.status-planned {
    color: #ffffff;
    background: #CDDC39;
}

.status-pending {
    color: #a66a13;
    background: #fff4df;
}

.dp-icon-btn {
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 1px solid var(--dp-border);
    border-radius: 8px;
    color: var(--dp-muted);
    background: var(--dp-surface);
}

.dp-icon-btn:hover {
    color: var(--dp-blue);
    border-color: var(--dp-blue);
}

.dp-agent-group > header {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 15px 17px;
    border-bottom: 1px solid var(--dp-border);
}

.dp-agent-avatar {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    color: var(--dp-blue);
    background: var(--dp-surface-soft);
}

.dp-agent-group > header div {
    display: grid;
    gap: 3px;
}

.dp-agent-group > header strong {
    color: var(--dp-text);
    font-size: 13px;
}

.dp-agent-group > header small {
    color: var(--dp-muted);
    font-size: 10px;
}

.dp-note-row {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 37px;
    border-top: 1px dashed var(--dp-border);
    color: var(--dp-muted);
    font-size: 11px;
}

.dp-note-row.priority-urgent {
    color: #d84658;
}

.dp-note-row.priority-important {
    color: #bd7a21;
}

.dp-note-row small {
    margin-left: auto;
    font-size: 9px;
}

.dp-note-row .is-completed {
    text-decoration: line-through;
    opacity: .55;
}

.dp-empty-state {
    display: grid;
    justify-items: center;
    gap: 8px;
    padding: 55px 20px;
    border: 1px dashed var(--dp-border);
    border-radius: 15px;
    color: var(--dp-muted);
    background: var(--dp-surface);
    text-align: center;
}

.dp-empty-state > i {
    margin-bottom: 5px;
    font-size: 27px;
    opacity: .6;
}

.dp-empty-state strong {
    color: var(--dp-text);
    font-size: 14px;
}

.dp-empty-state span {
    font-size: 11px;
}

.dp-overlay {
    position: fixed;
    z-index: 1060;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(12, 20, 35, .58);
    backdrop-filter: blur(4px);
}

.dp-overlay--top {
    z-index: 1080;
}

.dp-modal {
    display: flex;
    flex-direction: column;
    width: min(100%, 560px);
    max-height: min(92vh, 900px);
    overflow: hidden;
    border: 1px solid var(--dp-border);
    border-radius: 18px;
    background: var(--dp-surface);
    box-shadow: 0 24px 80px rgba(0, 0, 0, .25);
}

.dp-modal--wide {
    width: min(100%, 920px);
}

.dp-modal--sale {
    width: min(100%, 900px);
}

.dp-modal--sale-card {
    width: min(100%, 760px);
}

.dp-modal__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 17px 21px;
    border-bottom: 1px solid var(--dp-border);
    background: var(--dp-surface);
}

.dp-modal__header h2 {
    margin: 0;
    color: var(--dp-text);
    font-size: 18px;
    font-weight: 850;
}

.dp-close {
    display: grid;
    place-items: center;
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    border: 1px solid var(--dp-border);
    border-radius: 9px;
    color: var(--dp-muted);
    background: var(--dp-surface-soft);
}

.dp-modal__body {
    overflow: auto;
    padding: 19px 21px;
}

.dp-section-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
}

.dp-section-title > div {
    display: flex;
    align-items: center;
    gap: 9px;
    color: var(--dp-blue);
}

.dp-section-title strong {
    color: var(--dp-text);
    font-size: 13px;
}

.dp-section-title small {
    display: grid;
    place-items: center;
    min-width: 21px;
    height: 21px;
    padding: 0 5px;
    border-radius: 7px;
    color: var(--dp-muted);
    background: var(--dp-surface-soft);
    font-size: 10px;
}


.dp-section-title--delivery {
    gap: 14px;
    flex-wrap: wrap;
}

.dp-delivery-controls {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 14px;
    flex-wrap: wrap;
}

.dp-day-filter-switch {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 3px;
    border: 1px solid var(--dp-border);
    border-radius: 9px;
    background: var(--dp-surface-soft);
}

.dp-day-filter-switch button {
    min-height: 28px;
    padding: 0 11px;
    border: 0;
    border-radius: 6px;
    color: var(--dp-muted);
    background: transparent;
    font: inherit;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    transition: color .18s ease, background .18s ease, box-shadow .18s ease;
}

.dp-day-filter-switch button.active {
    color: var(--dp-blue);
    background: var(--dp-surface);
    box-shadow: 0 1px 3px rgba(15, 23, 42, .12);
}


.dp-view-switch {
    display: inline-flex;
    align-items: center;
    padding: 3px;
    gap: 2px;
    border: 1px solid var(--dp-border);
    border-radius: 9px;
    background: var(--dp-surface-soft);
}

.dp-view-switch button {
    display: grid;
    place-items: center;
    width: 30px;
    height: 28px;
    border: 0;
    border-radius: 6px;
    color: var(--dp-muted);
    background: transparent;
    cursor: pointer;
}

.dp-view-switch button.active {
    color: var(--dp-blue);
    background: var(--dp-surface);
    box-shadow: 0 1px 4px rgba(0, 0, 0, .12);
}

.dp-day-table-wrap {
    width: 100%;
    overflow-x: auto;
    border: 1px solid var(--dp-border);
    border-radius: 11px;
}

.dp-day-table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
    color: var(--dp-text);
    font-size: 12px;
}

.dp-day-table th,
.dp-day-table td {
    padding: 11px 12px;
    border-bottom: 1px solid var(--dp-border);
    text-align: left;
    vertical-align: middle;
}

.dp-day-table th {
    color: var(--dp-muted);
    background: var(--dp-surface-soft);
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

.dp-day-table tbody tr:last-child td { border-bottom: 0; }
.dp-day-table tbody tr:hover { background: var(--dp-surface-soft); }
.dp-day-table td strong { display: block; font-weight: 750; }
.dp-day-table td small { display: block; margin-top: 3px; color: var(--dp-muted); font-size: 10px; }
.dp-day-table__id { color: var(--dp-muted); white-space: nowrap; }
.dp-day-table__actions { white-space: nowrap; }
.dp-day-table__actions .dp-icon-btn { margin-left: 4px; }
.dp-day-table tr.is-target-sale { outline: 2px solid var(--dp-blue); outline-offset: -2px; }

.dp-section-title--notes {
    margin-top: 22px;
}

.dp-sale-cards {
    display: grid;
    grid-template-columns:repeat(2, minmax(0, 1fr));
    gap: 12px;

}

.dp-sale-card-wrap {
    min-width: 0;
    border-radius: 12px;
    padding: 10px;

}


.dp-sale-card-wrap :deep(.sale-card) {
    height: 100%;
}

.dp-sale-card-wrap.is-target-sale {
    outline: 3px solid var(--dp-blue);
    outline-offset: 3px;
    box-shadow: 0 0 0 6px rgba(36, 87, 214, .12);
    animation: dp-target-pulse 1.8s ease-in-out 2;
}

@keyframes dp-target-pulse {
    0%, 100% {
        box-shadow: 0 0 0 3px rgba(36, 87, 214, .08);
    }
    50% {
        box-shadow: 0 0 0 8px rgba(36, 87, 214, .2);
    }
}

.delivery-planning.is-dark .dp-sale-card-wrap.is-target-sale {
    box-shadow: 0 0 0 6px rgba(109, 145, 255, .18);
}

.dp-inline-empty {
    padding: 15px;
    border: 1px dashed var(--dp-border);
    border-radius: 10px;
    color: var(--dp-muted);
    font-size: 11px;
    text-align: center;
}

.dp-note-list {
    display: grid;
    gap: 8px;
}

.dp-note-item {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 12px;
    border: 1px solid var(--dp-border);
    border-left: 3px solid #8794a8;
    border-radius: 11px;
    background: var(--dp-surface);
}

.dp-note-item.priority-important {
    border-left-color: #e39a32;
}

.dp-note-item.priority-urgent {
    border-left-color: #df4558;
}

.dp-note-item.is-completed {
    opacity: .65;
}

.dp-note-check {
    flex: 0 0 25px;
    width: 25px;
    height: 25px;
    padding: 0;
    border: 0;
    color: var(--dp-muted);
    background: transparent;
    font-size: 17px;
}

.dp-note-item.is-completed .dp-note-check {
    color: #1b9b69;
}

.dp-note-item__content {
    flex: 1;
    min-width: 0;
}

.dp-note-item__title {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.dp-note-item__title strong {
    color: var(--dp-text);
    font-size: 12px;
}

.dp-note-item p {
    margin: 6px 0 0;
    color: var(--dp-muted);
    font-size: 11px;
    white-space: pre-wrap;
}

.dp-note-item small {
    display: block;
    margin-top: 6px;
    color: var(--dp-muted);
    font-size: 9px;
}

.dp-priority {
    padding: 3px 6px;
    border-radius: 5px;
    color: #69778d;
    background: var(--dp-surface-soft);
    font-size: 8px;
    font-weight: 800;
}

.dp-priority.priority-important {
    color: #a66a13;
    background: #fff4df;
}

.dp-priority.priority-urgent {
    color: #c9364a;
    background: #ffedf0;
}

.dp-note-item.is-completed .dp-note-item__title strong {
    text-decoration: line-through;
}

.dp-note-item__actions {
    display: flex;
    gap: 3px;
}

.dp-note-item__actions button {
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border: 0;
    border-radius: 7px;
    color: var(--dp-muted);
    background: transparent;
}

.dp-note-item__actions button:hover {
    color: var(--dp-blue);
    background: var(--dp-surface-soft);
}

.dp-field {
    display: grid;
    gap: 6px;
    margin-bottom: 13px;
}

.dp-field > span {
    color: var(--dp-text);
    font-size: 11px;
    font-weight: 800;
}

.dp-field > span small {
    color: var(--dp-muted);
    font-weight: 500;
}

.dp-field .form-control, .dp-field .form-select {
    min-height: 43px;
    border-color: var(--dp-border);
    border-radius: 9px;
    color: var(--dp-text);
    background-color: var(--dp-surface);
    font-size: 12px;
    box-shadow: none;
}

.dp-field textarea.form-control {
    min-height: 88px;
}

.dp-form-hint {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 4px 0 15px;
    padding: 10px;
    border-radius: 9px;
    color: var(--dp-muted);
    background: var(--dp-surface-soft);
    font-size: 10px;
}

.dp-form-hint i {
    color: var(--dp-blue);
}

.dp-modal__footer {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    padding-top: 14px;
    border-top: 1px solid var(--dp-border);
}

.dp-modal--sale .dp-modal__body {
    padding: 16px;
}

.dp-loading--inline {
    min-height: 38px;
    justify-content: flex-start;
    padding: 0 12px;
    margin: 0 0 10px;
    border: 1px solid var(--dp-border);
    border-radius: 10px;
    background: var(--dp-surface);
    font-size: 11px;
}

.dp-inline-loading {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 13px;
    color: var(--dp-muted);
    font-size: 11px;
}

.dp-load-more {
    display: flex;
    justify-content: center;
    padding: 12px 0 4px;
}

.dp-agent-group__toggle {
    display: block;
    width: 100%;
    padding: 0;
    border: 0;
    background: transparent;
    text-align: left;
}

.dp-agent-group__toggle header {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 15px 17px;
    border-bottom: 1px solid var(--dp-border);
}

.dp-agent-group__toggle header > div {
    display: grid;
    gap: 3px;
    flex: 1;
}

.dp-agent-group__toggle header strong {
    color: var(--dp-text);
    font-size: 13px;
}

.dp-agent-group__toggle header small {
    color: var(--dp-muted);
    font-size: 10px;
}

.dp-agent-group__toggle header > i {
    color: var(--dp-muted);
    font-size: 11px;
}

.dp-icon-btn--danger {
    color: #d64545;
}

.dp-icon-btn--danger:hover,
.dp-delete-card-button:hover {
    color: #fff;
    border-color: #d64545;
    background: #d64545;
}

.dp-modal--confirm {
    width: min(100%, 480px);
}

.dp-delete-warning {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding: 14px;
    border: 1px solid rgba(214, 69, 69, .2);
    border-radius: 12px;
    background: rgba(214, 69, 69, .06);
}

.dp-delete-warning__icon {
    display: grid;
    place-items: center;
    flex: 0 0 38px;
    width: 38px;
    height: 38px;
    border-radius: 11px;
    color: #d64545;
    background: rgba(214, 69, 69, .12);
}

.dp-delete-warning strong {
    display: block;
    color: var(--dp-text);
    font-size: 13px;
}

.dp-delete-warning p {
    margin: 5px 0 0;
    color: var(--dp-muted);
    font-size: 11px;
    line-height: 1.5;
}

.dp-btn--danger {
    color: #fff;
    border-color: #d64545;
    background: #d64545;
}

.dp-btn--danger:hover:not(:disabled) {
    color: #fff;
    border-color: #b92f2f;
    background: #b92f2f;
}

.dp-btn:disabled,
.dp-close:disabled {
    cursor: not-allowed;
    opacity: .6;
}

@media (max-width: 900px) {
    .dp-summary {
        grid-template-columns:repeat(2, minmax(0, 1fr));
    }

    .dp-sale-cards {
        grid-template-columns:1fr;
    }

    .dp-day {
        min-height: 100px;
        padding: 7px;
    }

    .dp-delivery-chip {
        font-size: 8px;
    }
}

@media (max-width: 640px) {
    .dp-section-title--delivery {
        align-items: flex-start;
    }

    .dp-delivery-controls {
        width: 100%;
        justify-content: space-between;
        gap: 8px;
    }

    .dp-day-filter-switch { flex: 1 1 auto; }
    .dp-view-switch { margin-left: auto; }

    .dp-header {
        align-items: flex-start;
        flex-direction: column;
        padding: 17px;
    }

    .dp-header__actions {
        width: 100%;
    }

    .dp-header__actions .dp-btn {
        flex: 1;
    }

    .dp-heading h1 {
        font-size: 21px;
    }

    .dp-summary {
        gap: 8px;
    }

    .dp-stat {
        min-height: 67px;
        padding: 10px;
        gap: 8px;
    }

    .dp-stat__icon {
        flex-basis: 32px;
        width: 32px;
        height: 32px;
    }

    .dp-stat strong {
        font-size: 17px;
    }

    .dp-stat small {
        font-size: 9px;
    }

    .dp-toolbar {
        align-items: stretch;
        flex-direction: column;
    }

    .dp-mode-switch {
        justify-content: center;
    }

    .dp-mode-switch button {
        flex: 1;
    }

    .dp-tabs {
        display: grid;
        grid-template-columns:repeat(3, minmax(0, 1fr));
    }

    .dp-tabs button {
        justify-content: center;
        flex-direction: column;
        gap: 4px;
        min-height: 51px;
        padding: 5px 2px;
        font-size: 9px;
    }

    .dp-month-nav {
        justify-content: center;
    }

    .dp-day {
        min-height: 78px;
        padding: 5px 4px;
    }

    .dp-day__top {
        justify-content: center;
        margin-bottom: 4px;
    }

    .dp-day__count, .dp-day__empty {
        display: none;
    }

    .dp-delivery-chip {
        padding: 3px;
        font-size: 0;
        text-align: center;
    }

    .dp-delivery-chip i {
        margin: 0;
        font-size: 9px;
    }

    .dp-more {
        text-align: center;
        font-size: 8px;
    }

    .dp-day__notes {
        justify-content: center;
        gap: 3px;
        padding-top: 4px;
    }

    .dp-day__notes small {
        display: none;
    }

    .dp-weekdays span {
        padding: 9px 2px;
        font-size: 8px;
    }

    .dp-legend {
        gap: 9px;
        font-size: 9px;
    }

    .dp-group__heading {
        gap: 8px;
        padding: 12px;
    }

    .dp-group__date {
        min-width: 0;
        flex-wrap: wrap;
        gap: 5px;
    }

    .dp-group__meta {
        margin-left: auto;
        font-size: 9px;
    }

    .dp-sale-row {
        gap: 6px;
    }

    .dp-sale-row strong {
        font-size: 10px;
    }

    .dp-status {
        padding: 4px 5px;
        font-size: 8px;
    }

    .dp-overlay {
        align-items: flex-end;
        padding: 0;
    }

    .dp-modal {
        width: 100%;
        max-height: 94vh;
        border-radius: 18px 18px 0 0;
    }

    .dp-modal__header {
        padding: 15px 17px;
    }

    .dp-modal__body {
        padding: 15px 17px;
    }

    .dp-modal__header h2 {
        font-size: 16px;
    }
}


.dp-agent-group__heading-row {
    display: flex;
    align-items: center;
    gap: 12px;
}

.dp-agent-group__heading-row .dp-agent-group__toggle {
    flex: 1;
    min-width: 0;
}

.dp-btn--calendar-agent {
    flex: 0 0 auto;
    white-space: nowrap;
    padding: 9px 13px;
    font-size: 12px;
}

.dp-btn--calendar-agent.active {
    background: rgba(37, 99, 235, .12);
    color: #2563eb;
    border-color: rgba(37, 99, 235, .28);
}

.dp-agent-calendar-filter {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin: 0 0 16px;
    padding: 12px 15px;
    border: 1px solid rgba(37, 99, 235, .22);
    border-radius: 12px;
    background: rgba(37, 99, 235, .07);
    color: var(--bs-body-color, #334155);
}

.dp-agent-calendar-filter button {
    border: 0;
    background: transparent;
    color: var(--bs-primary, #2563eb);
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
}

.dp-agent-calendar-filter small {
    opacity: .7;
}

@media (max-width: 640px) {
    .dp-agent-group__heading-row {
        align-items: stretch;
        flex-direction: column;
    }

    .dp-btn--calendar-agent {
        width: 100%;
    }

    .dp-agent-calendar-filter {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
