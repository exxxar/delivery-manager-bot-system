<template>
        <div class="dp-toolbar">
            <div class="dp-tabs" role="tablist" aria-label="Вид планировщика">
                <button type="button" :class="{ active: activeView === 'calendar' }" @click="activeView = 'calendar'">
                    <i class="fa-regular fa-calendar"></i><span>Календарь</span>
                </button>
                <button type="button" :class="{ active: activeView === 'date' }" @click="activeView = 'date'">
                    <i class="fa-solid fa-list"></i><span>По датам</span>
                </button>
                <button type="button" :class="{ active: activeView === 'agent' }" @click="activeView = 'agent'">
                    <i class="fa-solid fa-users"></i><span>По администраторам</span>
                </button>
            </div>

            <div class="dp-mode-switch" role="group" aria-label="Тип доставок">
                <button
                    type="button"
                    :class="{ active: planningMode === 'planned' }"
                    :aria-pressed="planningMode === 'planned'"
                    @click="setPlanningMode('planned')"
                >
                    <i class="fa-regular fa-calendar-check"></i>
                    <span>Планируемые</span>
                </button>
                <button
                    type="button"
                    :class="{ active: planningMode === 'actual' }"
                    :aria-pressed="planningMode === 'actual'"
                    @click="setPlanningMode('actual')"
                >
                    <i class="fa-solid fa-truck-fast"></i>
                    <span>Актуальные</span>
                </button>
            </div>

            <label v-if="activeView === 'calendar' && planningMode === 'planned'" class="dp-unfinished-toggle">
                <input v-model="includeUnfinishedSales" type="checkbox">
                <span class="dp-unfinished-toggle__box"><i class="fa-solid fa-check"></i></span>
                <span>Отображать незавершённые сделки</span>
            </label>

            <div class="dp-month-nav">
                <button type="button" aria-label="Предыдущий месяц" @click="changeMonth(-1)"><i
                    class="fa-solid fa-chevron-left"></i></button>
                <strong>{{ monthLabel }}</strong>
                <button type="button" aria-label="Следующий месяц" @click="changeMonth(1)"><i
                    class="fa-solid fa-chevron-right"></i></button>
            </div>
        </div>


</template>

<script>
import plannerVmMixin from './plannerVmMixin'
export default {
    name: 'PlannerToolbar',
    mixins: [plannerVmMixin],
}
</script>
