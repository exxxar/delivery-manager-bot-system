<template>
        <!-- МЕСЯЧНЫЙ КАЛЕНДАРЬ -->
        <div class="dp-calendar">
            <div v-if="activeCalendarAgentId !== null" class="dp-agent-calendar-filter">
                <div><i class="fa-solid fa-filter"></i> На календаре только продажи: <strong>{{
                        activeCalendarAgentName
                    }}</strong><small v-if="agentCalendarLoading"> · обновляем…</small></div>
                <button type="button" @click="clearAgentCalendarFilter"><i class="fa-solid fa-xmark"></i> Показать всех
                </button>
            </div>
            <div class="dp-weekdays">
                <span v-for="day in weekDays" :key="day">{{ day }}</span>
            </div>
            <div class="dp-calendar__grid">
                <button
                    v-for="day in calendarDays"
                    :key="day.date"
                    type="button"
                    class="dp-day"
                    :class="{
                            'is-outside': !day.inMonth,
                            'is-today': day.isToday,
                            'has-items': day.salesCount || day.notes.length,
                            'has-overdue-warning': day.overdueLevel === 'warning',
                            'has-overdue-critical': day.overdueLevel === 'critical',
                            'is-overdue': planningMode === 'planned' && day.date < toYmd(new Date()) && day.salesCount > 0
                        }"
                    :title="day.overdueLevel === 'critical'
                        ? 'Есть просроченные сделки более чем на 5 дней'
                        : day.overdueLevel === 'warning'
                            ? 'Есть просроченные сделки на 1–5 дней'
                            : ''"
                    @click="openDay(day.date)"
                >
                        <span class="dp-day__top">
                            <b>{{ day.dayNumber }}</b>
                            <span v-if="day.salesCount" class="dp-day__count">{{ day.salesCount }} достав.</span>
                        </span>
                    <span v-if="day.salesCount" class="dp-day__sales">
                            <span class="dp-delivery-chip">
                                <i class="fa-solid fa-truck"></i>{{ day.salesCount }} доставок · открыть
                            </span>
                            <small v-if="day.overdueWarningCount" class="dp-overdue-hint dp-overdue-hint--warning">
                                Просрочено 1–5 дн.: {{ day.overdueWarningCount }}
                            </small>
                            <small v-if="day.overdueCriticalCount" class="dp-overdue-hint dp-overdue-hint--critical">
                                Просрочено более 5 дн.: {{ day.overdueCriticalCount }}
                            </small>
                        </span>
                    <span v-if="day.notes.length" class="dp-day__notes">
                            <span
                                v-for="note in day.notes.slice(0, 3)"
                                :key="note.id"
                                class="dp-note-dot"
                                :class="[`priority-${note.priority}`, { completed: note.is_completed }]"
                                :title="note.title"
                            ></span>
                            <small>{{ day.notes.length }} замет.</small>
                        </span>
                    <span v-if="!day.salesCount && !day.notes.length" class="dp-day__empty">—</span>
                </button>
            </div>
            <div class="dp-legend">
                <span><i class="dp-legend__dot dp-legend__dot--delivery"></i> {{
                        planningMode === 'planned' ? 'Планируемая доставка' : 'Фактическая доставка'
                    }}</span>
                <span><i class="dp-legend__dot dp-legend__dot--normal"></i> Обычная заметка</span>
                <span><i class="dp-legend__dot dp-legend__dot--important"></i> Важная</span>
                <span><i class="dp-legend__dot dp-legend__dot--urgent"></i> Срочная</span>
                <span v-if="includeUnfinishedSales"><i class="dp-legend__dot dp-legend__dot--overdue-warning"></i> Просрочка 1–5 дней</span>
                <span v-if="includeUnfinishedSales"><i class="dp-legend__dot dp-legend__dot--overdue-critical"></i> Просрочка более 5 дней</span>
            </div>
        </div>


</template>

<script>
import plannerVmMixin from './plannerVmMixin'
export default {
    name: 'PlannerCalendar',
    mixins: [plannerVmMixin],
}
</script>
