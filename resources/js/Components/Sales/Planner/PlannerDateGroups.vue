<template>
        <!-- СПИСОК ПО ДАТАМ -->
        <div class="dp-groups">
            <article v-for="group in dateGroups" :key="group.date" class="dp-group">
                <button class="dp-group__heading" type="button" @click="openDay(group.date)">
                    <span class="dp-group__date"><b>{{
                            formatDayNumber(group.date)
                        }}</b><span>{{ formatWeekday(group.date) }}</span></span>
                    <span class="dp-group__meta">{{ group.count }} доставок · {{ notesForDate(group.date).length }} заметок</span>
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
                <div class="dp-group__sales">
                    <div v-for="note in notesForDate(group.date)" :key="`note-${note.id}`" class="dp-note-row"
                         :class="`priority-${note.priority}`">
                        <i class="fa-regular fa-note-sticky"></i><span :class="{ 'is-completed': note.is_completed }">{{
                            note.title
                        }}</span><small>{{ priorityLabel(note.priority) }}</small>
                    </div>
                    <div v-if="!group.count && !notesForDate(group.date).length" class="dp-inline-empty">На эту дату нет
                        доставок и заметок.
                    </div>
                </div>
            </article>
            <div v-if="!dateGroups.length" class="dp-empty-state"><i class="fa-regular fa-calendar-xmark"></i><strong>Доставок
                пока нет</strong><span>{{
                    planningMode === 'planned' ? 'В этом месяце нет сделок со статусом «Планируется».' : 'В этом месяце нет завершённых доставок.'
                }}</span></div>
        </div>


</template>

<script>
import plannerVmMixin from './plannerVmMixin'
export default {
    name: 'PlannerDateGroups',
    mixins: [plannerVmMixin],
}
</script>
