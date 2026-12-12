<template>
        <!-- ГРУППИРОВКА ПО АДМИНИСТРАТОРАМ -->
        <div class="dp-groups">
            <article v-for="agent in agentGroups" :key="agent.agent_id ?? 'without-agent'" class="dp-agent-group">
                <div class="dp-agent-group__heading-row">
                    <button type="button" class="dp-agent-group__toggle" @click="openAgent(agent)">
                        <header>
                            <span class="dp-agent-avatar"><i class="fa-solid fa-user"></i></span>
                            <div><strong>{{ agent.agent_name }}</strong><small>{{ agent.count }} доставок</small></div>
                            <i class="fa-solid"
                               :class="selectedAgentId === (agent.agent_id ?? 0) ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                        </header>
                    </button>
                    <button
                        type="button"
                        class="dp-btn dp-btn--calendar-agent"
                        :class="{ active: activeCalendarAgentId === (agent.agent_id ?? 0) }"
                        @click.stop="showAgentOnCalendar(agent)"
                    >
                        <i class="fa-regular fa-calendar-check"></i>
                        {{
                            activeCalendarAgentId === (agent.agent_id ?? 0) ? 'Уже на календаре' : 'Отобразить на календаре'
                        }}
                    </button>
                </div>
                <div v-if="selectedAgentId === (agent.agent_id ?? 0)" class="dp-agent-group__sales">
                    <div v-if="selectedAgentLoading" class="dp-inline-loading"><span class="dp-spinner"></span>
                        Загружаем сделки…
                    </div>
                    <template v-else>
                        <div v-for="sale in selectedAgentSales" :key="sale.id" class="dp-sale-row">
                            <div><strong>{{
                                    sale.title || `Сделка #${sale.id}`
                                }}</strong><small>{{ formatDate(saleDate(sale)) }} · #{{ sale.id }}</small></div>
                            <span class="dp-status"
                                  :class="`status-${sale.status}`">{{ saleStatuses[sale.status] || sale.status }}</span>
                            <button type="button" class="dp-icon-btn" title="Редактировать сделку"
                                    @click="editSale(sale)"><i class="fa-regular fa-pen-to-square"></i></button>
                            <button type="button" class="dp-icon-btn dp-icon-btn--danger"
                                    title="Удалить сделку" @click.stop="requestSaleDelete(sale)">
                                <i class="fa-regular fa-trash-can"></i>
                            </button>
                        </div>
                        <div v-if="!selectedAgentSales.length" class="dp-inline-empty">Сделок нет.</div>
                        <div v-if="selectedAgentData && selectedAgentData.current_page < selectedAgentData.last_page"
                             class="dp-load-more">
                            <button type="button" class="dp-btn dp-btn--light dp-btn--small"
                                    @click="loadAgentPage(selectedAgentData.current_page + 1)">Показать ещё
                            </button>
                        </div>
                    </template>
                </div>
            </article>
            <div v-if="!agentGroups.length" class="dp-empty-state"><i class="fa-solid fa-users"></i><strong>Нет доставок
                по администраторам</strong><span>{{
                    planningMode === 'planned' ? 'Укажите дату доставки и установите статус «Планируется».' : 'В этом периоде нет завершённых доставок с указанной датой.'
                }}</span></div>
        </div>


</template>

<script>
import plannerVmMixin from './plannerVmMixin'
export default {
    name: 'PlannerAgentGroups',
    mixins: [plannerVmMixin],
}
</script>
