<template>
    <!-- ДЕТАЛИ ВЫБРАННОГО ДНЯ -->
    <div v-if="selectedDate" class="dp-overlay" @click.self="selectedDate = null">
        <section class="dp-modal dp-modal--wide" role="dialog" aria-modal="true"
                 :aria-label="`План на ${formatDate(selectedDate)}`">
            <header class="dp-modal__header">
                <div><span class="dp-eyebrow">План на день</span>
                    <h2>{{ formatLongDate(selectedDate) }}</h2></div>
                <button type="button" class="dp-close" aria-label="Закрыть" @click="selectedDate = null"><i
                    class="fa-solid fa-xmark"></i></button>
            </header>
            <div class="dp-modal__body">
                <div class="dp-section-title dp-section-title--delivery">
                    <div><i class="fa-solid fa-truck-fast"></i><strong>Доставки</strong><small>{{
                            selectedDaySalesFiltered.length
                        }}</small></div>
                    <div class="dp-delivery-controls ">
                        <div class="dp-day-filter-switch" role="group" aria-label="Фильтр доставок за день">
                            <button type="button"
                                    :class="{ active: selectedDaySalesMode === 'planned' }"
                                    :aria-pressed="selectedDaySalesMode === 'planned'"
                                    @click="vm.setSelectedDaySalesMode('planned')">
                                Планируемые
                            </button>
                            <button type="button"
                                    :class="{ active: selectedDaySalesMode === 'all' }"
                                    :aria-pressed="selectedDaySalesMode === 'all'"
                                    @click="vm.setSelectedDaySalesMode('all')">
                                Все за день
                            </button>
                        </div>
                        <div class="dp-view-switch" role="group" aria-label="Формат отображения доставок">
                            <button type="button" :class="{ active: selectedDayDisplayMode === 'cards' }"
                                    :aria-pressed="selectedDayDisplayMode === 'cards'"
                                    title="Карточки" aria-label="Карточки"
                                    @click="selectedDayDisplayMode = 'cards'"><i class="fa-solid fa-grip"></i></button>
                            <button type="button" :class="{ active: selectedDayDisplayMode === 'table' }"
                                    :aria-pressed="selectedDayDisplayMode === 'table'"
                                    title="Таблица" aria-label="Таблица"
                                    @click="selectedDayDisplayMode = 'table'"><i class="fa-solid fa-table-list"></i></button>
                        </div>
                        <button type="button" class="dp-btn dp-btn--small dp-btn--primary" @click="openNewSale">
                            <i class="fa-solid fa-plus"></i> Добавить продажу
                        </button>
                    </div>
                </div>
                <div v-if="selectedDayLoading" class="dp-inline-loading"><span class="dp-spinner"></span> Загружаем
                    доставки за день…
                </div>
                <div v-else-if="selectedDaySalesFiltered.length && selectedDayDisplayMode === 'cards'" class="dp-sale-cards">
                    <div
                        v-for="sale in (selectedDate ? selectedDaySalesFiltered : [])"
                        :key="sale.id"
                        class="dp-sale-card-wrap"
                        :class="{ 'is-target-sale': Number(sale.id) === targetSaleId }"
                        :data-sale-id="sale.id"
                    >
                        <SaleCard
                            :sale="sale"
                            :field_visible="{}"
                            :saleStatuses="saleStatuses"
                            @toggle-selection="selectedSaleId = $event"
                            @open-comments="vm.$emit('open-sale-comments', $event)"
                        >
                            <template #actions>
                                <button type="button" class="sale-card__menu-button" title="Редактировать"
                                        @click.stop="editSale(sale)"><i class="fa-solid fa-pen"></i></button>
                                <button type="button" class="sale-card__menu-button dp-delete-card-button"
                                        title="Удалить сделку" @click.stop="requestSaleDelete(sale)">
                                    <i class="fa-regular fa-trash-can"></i>
                                </button>
                            </template>
                        </SaleCard>
                    </div>
                </div>
                <div v-else-if="selectedDaySalesFiltered.length && selectedDayDisplayMode === 'table'" class="dp-day-table-wrap">
                    <table class="dp-day-table">
                        <thead>
                        <tr>
                            <th><button type="button" class="dp-table-sort" @click="toggleDaySort('id')">№ <i :class="daySortIcon('id')"></i></button></th>
                            <th><button type="button" class="dp-table-sort" @click="toggleDaySort('title')">Сделка <i :class="daySortIcon('title')"></i></button></th>
                            <th><button type="button" class="dp-table-sort" @click="toggleDaySort('agent')">Админ <i :class="daySortIcon('agent')"></i></button></th>
                            <th><button type="button" class="dp-table-sort" @click="toggleDaySort('total_price')">Сумма <i :class="daySortIcon('total_price')"></i></button></th>
                            <th><button type="button" class="dp-table-sort" @click="toggleDaySort('status')">Статус <i :class="daySortIcon('status')"></i></button></th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr v-for="sale in sortedSelectedDaySales" :key="sale.id"
                            :class="{ 'is-target-sale': Number(sale.id) === targetSaleId }">
                            <td class="dp-day-table__id">#{{ sale.id }}</td>
                            <td><strong>{{ sale.title || sale.name || `Сделка #${sale.id}` }}</strong>
                                <small v-if="sale.planned_delivery_date">{{ formatDate(sale.planned_delivery_date) }}</small></td>
                            <td>{{ sale.agent?.name || sale.agent_id || 'Не указан' }}</td>
                            <td>{{ sale.total_price ?? '—' }} ₽</td>
                            <td><span class="dp-status" :class="`status-${sale.status}`">{{ saleStatuses[sale.status] || sale.status }}</span></td>
                            <td class="dp-day-table__actions d-flex">
                                <button type="button" class="dp-icon-btn" title="Редактировать" aria-label="Редактировать" @click="editSale(sale)"><i class="fa-regular fa-pen-to-square"></i></button>
                                <button type="button" class="dp-icon-btn dp-icon-btn--danger" title="Удалить" aria-label="Удалить" @click.stop="requestSaleDelete(sale)"><i class="fa-regular fa-trash-can"></i></button>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else-if="!selectedDayLoading && selectedDaySales.length" class="dp-inline-empty">
                    {{ selectedDaySalesMode === 'planned' ? 'На эту дату нет планируемых доставок.' : 'На эту дату доставок нет.' }}
                </div>
                <div v-else-if="!selectedDayLoading" class="dp-inline-empty">На эту дату доставок нет.</div>
                <div v-if="selectedDayData && selectedDayData.current_page < selectedDayData.last_page"
                     class="dp-load-more">
                    <button type="button" class="dp-btn dp-btn--light dp-btn--small" :disabled="selectedDayLoading"
                            @click="loadDayPage(selectedDayData.current_page + 1)">Показать ещё
                    </button>
                </div>
                <div class="dp-section-title dp-section-title--notes">
                    <div><i class="fa-regular fa-note-sticky"></i><strong>Мои
                        заметки</strong><small>{{ selectedDayNotes.length }}</small></div>
                    <button type="button" class="dp-btn dp-btn--small dp-btn--primary" @click="openNewNote"><i
                        class="fa-solid fa-plus"></i> Добавить
                    </button>
                </div>
                <div v-if="selectedDayNotes.length" class="dp-note-list">
                    <article v-for="note in selectedDayNotes" :key="note.id" class="dp-note-item"
                             :class="[`priority-${note.priority}`, { 'is-completed': note.is_completed }]">
                        <button type="button" class="dp-note-check"
                                :aria-label="note.is_completed ? 'Вернуть в работу' : 'Отметить выполненной'"
                                @click="toggleNote(note)"><i
                            :class="note.is_completed ? 'fa-solid fa-check-circle' : 'fa-regular fa-circle'"></i>
                        </button>
                        <div class="dp-note-item__content">
                            <div class="dp-note-item__title"><strong>{{ note.title }}</strong><span
                                class="dp-priority"
                                :class="`priority-${note.priority}`">{{ priorityLabel(note.priority) }}</span></div>
                            <p v-if="note.body">{{ note.body }}</p><small v-if="note.sale">Связана со сделкой
                            #{{ note.sale.id }} · {{ note.sale.title }}</small></div>
                        <div class="dp-note-item__actions">
                            <button type="button" title="Изменить" @click="editNote(note)"><i
                                class="fa-regular fa-pen-to-square"></i></button>
                            <button type="button" title="Удалить" @click="deleteNote(note)"><i
                                class="fa-regular fa-trash-can"></i></button>
                        </div>
                    </article>
                </div>
                <div v-else class="dp-inline-empty">На этот день личных заметок нет.</div>
            </div>
        </section>
    </div>
</template>
<script>
import plannerVmMixin from './plannerVmMixin'
import SaleCard from '../Forms/SaleCard.vue'
export default {
    name: 'PlannerDayModal',
    mixins: [plannerVmMixin],
    components: {SaleCard},
    data() {
        return {
            daySortField: 'id',
            daySortDirection: 'desc',
        }
    },
    computed: {
        sortedSelectedDaySales() {
            const rows = [...(this.selectedDaySalesFiltered || [])]
            const field = this.daySortField
            const direction = this.daySortDirection === 'asc' ? 1 : -1
            const getValue = sale => {
                if (field === 'agent') return sale.agent?.name || sale.agent_id || ''
                if (field === 'title') return sale.title || sale.name || `Сделка #${sale.id}`
                if (field === 'status') return this.saleStatuses?.[sale.status] || sale.status || ''
                return sale[field]
            }
            return rows.sort((a, b) => {
                const av = getValue(a)
                const bv = getValue(b)
                const aEmpty = av === null || av === undefined || av === ''
                const bEmpty = bv === null || bv === undefined || bv === ''
                if (aEmpty || bEmpty) return aEmpty === bEmpty ? 0 : (aEmpty ? 1 : -1)
                let result
                if (field === 'id' || field === 'total_price') {
                    result = Number(av) - Number(bv)
                    if (!Number.isFinite(result)) result = String(av).localeCompare(String(bv), 'ru')
                } else {
                    result = String(av).localeCompare(String(bv), 'ru', {numeric: true, sensitivity: 'base'})
                }
                return result * direction
            })
        },
    },
    methods: {
        toggleDaySort(field) {
            if (this.daySortField === field) {
                this.daySortDirection = this.daySortDirection === 'asc' ? 'desc' : 'asc'
            } else {
                this.daySortField = field
                this.daySortDirection = 'asc'
            }
        },
        daySortIcon(field) {
            if (this.daySortField !== field) return 'fa-solid fa-sort'
            return this.daySortDirection === 'asc' ? 'fa-solid fa-sort-up' : 'fa-solid fa-sort-down'
        },
    },
}
</script>

<style scoped>
.dp-table-sort {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 2px;
    border: 0;
    background: transparent;
    color: inherit;
    font: inherit;
    font-weight: 700;
    text-transform: inherit;
    cursor: pointer;
}
.dp-table-sort i {
    opacity: .65;
    font-size: .85em;
}
.dp-table-sort:hover,
.dp-table-sort:focus-visible {
    color: var(--bs-primary, #2457c5);
}
</style>
