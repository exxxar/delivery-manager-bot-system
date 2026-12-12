<template>
<div class="dp-page-heading-summary">
        <header class="dp-header">
            <div class="dp-heading">
                <span class="dp-heading__icon"><i class="fa-solid fa-calendar-days"></i></span>
                <div>
                    <div class="dp-eyebrow">Управление доставками</div>
                    <h1>Планировщик</h1>
                    <p>Планируемые и завершённые доставки, а также ваши личные задачи</p>
                </div>
            </div>
            <div class="dp-header__actions">
                <button class="dp-btn dp-btn--light" type="button" @click="goToday">
                    <i class="fa-solid fa-calendar-day"></i> Сегодня
                </button>
                <button class="dp-btn dp-btn--primary" type="button" @click="openNewNote">
                    <i class="fa-solid fa-plus"></i> Личная заметка
                </button>
            </div>
        </header>

        <div class="dp-summary">
            <div class="dp-stat">
                <span class="dp-stat__icon dp-stat__icon--blue"><i class="fa-solid fa-truck-fast"></i></span>
                <span><strong>{{ planningTotal }}</strong><small>Доставок в периоде</small></span>
            </div>
            <div class="dp-stat">
                <span class="dp-stat__icon dp-stat__icon--violet"><i class="fa-regular fa-note-sticky"></i></span>
                <span><strong>{{ notesStore.items.length }}</strong><small>Моих заметок</small></span>
            </div>
            <div class="dp-stat">
                <span class="dp-stat__icon dp-stat__icon--green"><i class="fa-solid fa-check"></i></span>
                <span><strong>{{ completedNotesCount }}</strong><small>Выполнено</small></span>
            </div>
            <div class="dp-stat">
                <span class="dp-stat__icon dp-stat__icon--orange"><i class="fa-solid fa-bell"></i></span>
                <span><strong>{{ urgentNotesCount }}</strong><small>Срочных заметок</small></span>
            </div>
        </div>


</div>
</template>

<script>
import plannerVmMixin from './plannerVmMixin'
export default {
    name: 'PlannerHeader',
    mixins: [plannerVmMixin],
}
</script>
