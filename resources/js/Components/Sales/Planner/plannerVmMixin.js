const stateKeys = [
    'salesStore', 'notesStore', 'currentMonth', 'activeView', 'planningMode',
    'includeUnfinishedSales', 'selectedDaySalesMode', 'selectedDayDisplayMode',
    'selectedDate', 'selectedDayData', 'selectedDayLoading', 'selectedDayRequestToken',
    'selectedAgentId', 'selectedAgentData', 'selectedAgentLoading', 'selectedAgentRequestToken',
    'activeCalendarAgentId', 'activeCalendarAgentName', 'agentCalendarSummary',
    'agentCalendarLoading', 'agentCalendarRequestToken', 'loadToken', 'selectedSaleId',
    'saleCardModalOpen', 'focusedSale', 'targetSaleId', 'targetSaleDate',
    'routeNavigationInProgress', 'noteModalOpen', 'saleFormOpen', 'editingSale',
    'saleFormPrefill', 'saleToDelete', 'deletingSale', 'isDark', 'themeObserver',
    'weekDays', 'saleStatuses', 'noteForm',
    'monthLabel', 'rangeStart', 'rangeEnd', 'calendarDays', 'selectedDaySales',
    'selectedDaySalesFiltered', 'selectedAgentSales', 'calendarSummary', 'planningTotal',
    'selectedDayNotes', 'completedNotesCount', 'urgentNotesCount', 'dateGroups', 'agentGroups'
]

const methodNames = [
    'toYmd', 'emptyNoteForm', 'openSaleFromRoute', 'openNoteFromRoute',
    'closeSaleCardModal', 'loadData', 'handleScopeChange', 'salesCountForDate',
    'overdueForDate', 'openDay', 'loadDayPage', 'showAgentOnCalendar',
    'clearAgentCalendarFilter', 'loadAgentCalendarSummary', 'openAgent',
    'loadAgentPage', 'setPlanningMode', 'saleDate', 'notesForDate',
    'changeMonth', 'goToday', 'openNewNote', 'editNote', 'saveNote',
    'toggleNote', 'deleteNote', 'requestSaleDelete', 'cancelSaleDelete',
    'confirmSaleDelete', 'openNewSale', 'editSale', 'onSaleSaved',
    'formatDate', 'formatLongDate', 'formatWeekday', 'formatDayNumber', 'priorityLabel'
]

const computed = Object.fromEntries(stateKeys.map(key => [key, {
    get() { return this.vm[key] },
    set(value) { this.vm[key] = value }
}]))

const methods = Object.fromEntries(methodNames.map(name => [name, function (...args) {
    return this.vm[name](...args)
}]))

export default {
    props: { vm: { type: Object, required: true } },
    computed,
    methods
}
