<template>
    <article
        class="sale-card"
        :class="{
            'sale-card--planned': isPlanned,
            'sale-card--planned-expanded': isPlanned && plannedExpanded
        }"
    >
        <!-- Планируемые сделки по умолчанию показываются компактной полоской. -->
        <div
            v-if="isPlanned && !plannedExpanded"
            class="sale-card__planned-strip"
        >
            <div
                class="sale-card__planned-main"
                role="button"
                tabindex="0"
                :aria-label="`Выбрать планируемую сделку №${sale.id}`"
                @click="$emit('toggle-selection', sale.id)"
                @keydown.enter.prevent="$emit('toggle-selection', sale.id)"
                @keydown.space.prevent="$emit('toggle-selection', sale.id)"
            >
                <span class="sale-card__planned-marker">
                    <i class="fa-regular fa-calendar"></i>
                    План
                </span>

                <span class="sale-card__id">#{{ sale.id }}</span>

                <strong class="sale-card__planned-title">
                    {{ sale.title || 'Сделка без названия' }}
                </strong>

                <span class="sale-card__planned-date">
                    <i class="fa-solid fa-truck-fast"></i>
                    {{ sale.actual_delivery_date || 'Дата не указана' }}
                </span>
            </div>

            <div class="sale-card__planned-actions" @click.stop>
                <div class="sale-card__actions">
                    <slot name="actions" />
                </div>
                <button
                    type="button"
                    class="sale-card__expand-button"
                    aria-label="Развернуть планируемую сделку"
                    title="Развернуть"
                    @click="togglePlannedCard"
                >
                    <i class="fa-solid fa-chevron-down"></i>
                </button>
            </div>
        </div>

        <template v-else>
            <div class="sale-card__header" @click="$emit('toggle-selection', sale.id)">
                <div class="sale-card__header-left">
                    <div class="sale-card__badges">
                        <!-- Тип расчёта -->
                        <span
                            v-if="sale.payment_type === 0"
                            class="sale-card__payment"
                            :class="sale.sale_date ? 'sale-card__payment--cash' : 'sale-card__payment--pending'"
                            :title="sale.sale_date ? 'Наличный расчёт' : 'Наличный расчёт · продажа не завершена'"
                        >
                        <i class="fa-solid fa-money-bill-wave"></i>
                        <i v-if="!sale.sale_date" class="fa-regular fa-clock"></i>
                    </span>

                        <span
                            v-else-if="sale.payment_type === 1"
                            class="sale-card__payment sale-card__payment--card"
                            title="Безналичный расчёт"
                        >
                        <i class="fa-solid fa-credit-card"></i>
                    </span>

                        <!-- ID -->
                        <span class="sale-card__id">#{{ sale.id }}</span>

                        <!-- Статус -->
                        <span class="sale-card__status" :class="statusClass">
                        <span class="sale-card__status-dot"></span>
                        {{ saleStatuses[sale.status] || sale.status || 'Статус не указан' }}
                    </span>
                    </div>
                </div>

                <!-- Меню всегда справа -->
                <div class="sale-card__actions" @click.stop>
                    <slot name="actions" />
                </div>
            </div>

            <div v-if="isPlanned" class="sale-card__planned-expanded-tools">
            <span class="sale-card__planned-expanded-label">
                <i class="fa-regular fa-calendar"></i>
                Планируемая задача
            </span>
                <button
                    type="button"
                    class="sale-card__collapse-button"
                    @click="togglePlannedCard"
                >
                    <i class="fa-solid fa-chevron-up"></i>
                    Свернуть
                </button>
            </div>

            <!-- Название сделки -->
            <h3 class="sale-card__title">
                {{ sale.title || 'Сделка без названия' }}
            </h3>

            <p v-if="field_visible?.description || true" class="sale-card__description">
                {{ sale.description || 'Описание не добавлено' }}
            </p>

            <div class="sale-card__details">
                <div v-if="field_visible?.actual_delivery_date || true" class="sale-card__detail">
                <span class="sale-card__detail-icon sale-card__detail-icon--blue">
                    <i class="fa-solid fa-truck-fast"></i>
                </span>
                    <span class="sale-card__detail-content">
                    <span class="sale-card__label">{{ sale.status === 'planned' ? 'Планируемая дата доставки' : 'Фактическая дата доставки' }}</span>
                    <strong>{{ sale.actual_delivery_date || 'Не указана' }}</strong>
                </span>
                </div>

                <div v-if="field_visible?.agent_id || true" class="sale-card__detail">
                <span class="sale-card__detail-icon sale-card__detail-icon--violet">
                    <i class="fa-solid fa-user-pen"></i>
                </span>
                    <span class="sale-card__detail-content">
                    <span class="sale-card__label">Оформил заказ</span>
                    <strong>{{ sale.agent?.name || sale.agent_id || 'Не указан' }}</strong>
                </span>
                </div>

                <div v-if="field_visible?.payment_type || false" class="sale-card__detail">
                <span class="sale-card__detail-icon sale-card__detail-icon--green">
                    <i class="fa-solid fa-wallet"></i>
                </span>
                    <span class="sale-card__detail-content">
                    <span class="sale-card__label">Тип оплаты</span>
                    <strong>
                        {{ sale.payment_type === 0 ? 'Наличный расчёт' : sale.payment_type === 1 ? 'Безналичный расчёт' : 'Не указан' }}
                    </strong>
                </span>
                </div>

                <div v-if="field_visible?.quantity || false" class="sale-card__detail">
                <span class="sale-card__detail-icon sale-card__detail-icon--orange">
                    <i class="fa-solid fa-boxes-stacked"></i>
                </span>
                    <span class="sale-card__detail-content">
                    <span class="sale-card__label">Количество товара</span>
                    <strong>{{ sale.quantity ?? 'Не указано' }} ед.</strong>
                </span>
                </div>

                <div v-if="field_visible?.total_price || false" class="sale-card__detail">
                <span class="sale-card__detail-icon sale-card__detail-icon--green">
                    <i class="fa-solid fa-ruble-sign"></i>
                </span>
                    <span class="sale-card__detail-content">
                    <span class="sale-card__label">Сумма заказа</span>
                    <strong>{{ sale.total_price ?? '—' }} ₽</strong>
                </span>
                </div>

                <div v-if="field_visible?.customer_id || false" class="sale-card__detail">
                <span class="sale-card__detail-icon sale-card__detail-icon--blue">
                    <i class="fa-solid fa-user"></i>
                </span>
                    <span class="sale-card__detail-content">
                    <span class="sale-card__label">Клиент</span>
                    <strong>{{ sale.customer?.name || sale.customer_id || 'Не указан' }}</strong>
                </span>
                </div>

                <div v-if="field_visible?.supplier_id || false" class="sale-card__detail">
                <span class="sale-card__detail-icon sale-card__detail-icon--orange">
                    <i class="fa-solid fa-warehouse"></i>
                </span>
                    <span class="sale-card__detail-content">
                    <span class="sale-card__label">Поставщик</span>
                    <strong>{{ sale.supplier?.name || sale.supplier_id || 'Не указан' }}</strong>
                </span>
                </div>

                <div v-if="field_visible?.created_by_id || false" class="sale-card__detail">
                <span class="sale-card__detail-icon sale-card__detail-icon--violet">
                    <i class="fa-solid fa-user-shield"></i>
                </span>
                    <span class="sale-card__detail-content">
                    <span class="sale-card__label">Старший администратор</span>
                    <strong>{{ sale.creator?.name || sale.created_by_id || 'Не указан' }}</strong>
                </span>
                </div>

                <div v-if="field_visible?.product_id || false" class="sale-card__detail">
                <span class="sale-card__detail-icon sale-card__detail-icon--blue">
                    <i class="fa-solid fa-box"></i>
                </span>
                    <span class="sale-card__detail-content">
                    <span class="sale-card__label">Товар</span>
                    <strong>{{ sale.product?.name || sale.product_id || 'Не указан' }}</strong>
                </span>
                </div>
            </div>

            <div v-if="!sale.payment_document_name && sale.payment_type === 1" class="sale-card__warning">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>
                <strong>Чек не прикреплён.</strong>
                К сделке не добавлен платёжный документ.
            </span>
            </div>

            <div class="sale-card__footer">
                <button
                    type="button"
                    class="sale-card__comments"
                    :aria-label="`Открыть комментарии к сделке №${sale.id}. Количество: ${sale.comments_count ?? 0}`"
                    @click.stop="$emit('open-comments', sale)"
                >
                    <i class="fa-regular fa-comments"></i>
                    <span>{{ sale.comments_count ?? 0 }}</span>
                    <span>{{ commentWord(sale.comments_count ?? 0) }}</span>
                </button>
            </div>
        </template>
    </article>
</template>

<script>
export default {
    name: 'SaleCard',

    emits: ['toggle-selection', 'open-comments'],

    props: {
        sale: {
            type: Object,
            required: true
        },
        field_visible: {
            type: Object,
            default: () => ({})
        },
        saleStatuses: {
            type: Object,
            required: true
        }
    },

    data() {
        return {
            plannedExpanded: false,
        };
    },

    watch: {
        'sale.id'() {
            this.plannedExpanded = false;
        },
        'sale.status'() {
            this.plannedExpanded = false;
        },
    },

    computed: {
        isPlanned() {
            return this.sale?.status === 'planned';
        },

        statusClass() {
            return {
                'status--pending': this.sale.status === 'pending',
                'status--assigned': this.sale.status === 'assigned',
                'status--delivered': this.sale.status === 'delivered',
                'status--completed': this.sale.status === 'completed',
                'status--rejected': this.sale.status === 'rejected',
                'status--planned': this.sale.status === 'planned',
                'status--default': ![
                    'pending',
                    'assigned',
                    'delivered',
                    'completed',
                    'rejected',
                    'planned',
                ].includes(this.sale.status)
            };
        }
    },

    methods: {
        togglePlannedCard() {
            if (!this.isPlanned) return;
            this.plannedExpanded = !this.plannedExpanded;
        },

        commentWord(count) {
            const n = Math.abs(Number(count) || 0) % 100;
            const last = n % 10;
            if (n > 10 && n < 20) return 'комментариев';
            if (last > 1 && last < 5) return 'комментария';
            if (last === 1) return 'комментарий';
            return 'комментариев';
        }
    }
};
</script>

<style scoped>
.sale-card {
    --sale-blue: #2457d6;
    --sale-text: #17233b;
    --sale-muted: #778399;
    --sale-border: #e5eaf2;

    position: relative;
    width: 100%;
    overflow: visible;
    color: var(--sale-text);
    border-radius: 18px;
    transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
    border: none;
    background: transparent;
    box-shadow: none;
    padding: 0;
}

.sale-card:hover {
    border-color: #cbd8f4;
    box-shadow: 0 10px 26px rgba(25, 45, 82, .09);
    transform: translateY(-2px);
}

/* Компактная полоска для планируемых сделок */
.sale-card__planned-strip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-width: 0;
    padding: 11px 13px;
    border: 1px solid #dce8b0;
    border-left: 4px solid #a3b82c;
    border-radius: 12px;
    background: linear-gradient(105deg, #f8fbe9 0%, #ffffff 78%);
}

.sale-card__planned-main {
    display: flex;
    align-items: center;
    gap: 9px;
    flex: 1 1 auto;
    min-width: 0;
    cursor: pointer;
    outline: none;
}

.sale-card__planned-main:focus-visible {
    border-radius: 8px;
    box-shadow: 0 0 0 3px rgba(163, 184, 44, .22);
}

.sale-card__planned-marker {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex: 0 0 auto;
    padding: 5px 8px;
    color: #53640c;
    background: #edf4c9;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
}

.sale-card__planned-title {
    min-width: 0;
    overflow: hidden;
    color: #35410c;
    font-size: 13px;
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.sale-card__planned-date {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex: 0 0 auto;
    color: #65722b;
    font-size: 12px;
    white-space: nowrap;
}

.sale-card__planned-actions {
    display: flex;
    align-items: center;
    gap: 7px;
    flex: 0 0 auto;
}

.sale-card__planned-actions .sale-card__actions {
    flex: 0 0 36px;
    width: 36px;
    height: 36px;
}

.sale-card__expand-button,
.sale-card__collapse-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-width: 34px;
    height: 34px;
    padding: 0 10px;
    color: #596b16;
    background: #eef4d5;
    border: 1px solid #dce8b0;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: background .2s ease, border-color .2s ease;
}

.sale-card__expand-button:hover,
.sale-card__collapse-button:hover {
    background: #e4edbd;
    border-color: #cbdc8b;
}

.sale-card__planned-expanded-tools {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 10px;
    padding: 7px 10px;
    background: #f8fbe9;
    border: 1px solid #e6edc9;
    border-radius: 9px;
}

.sale-card__planned-expanded-label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #65722b;
    font-size: 11px;
    font-weight: 750;
}

/* Шапка: информация слева, меню справа */
.sale-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    cursor: pointer;
}

.sale-card__header-left {
    display: flex;
    align-items: center;
    flex: 1 1 auto;
    min-width: 0;
    overflow: hidden;
}

/* Тип расчёта, ID и статус в одну строку */
.sale-card__badges {
    display: flex;
    align-items: center;
    flex-wrap: nowrap;
    gap: 7px;
    min-width: 0;
    overflow: hidden;
}

/* Фиксированная область меню справа */
.sale-card__actions {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 40px;
    width: 40px;
    height: 40px;
    margin-left: auto;
}

.sale-card__actions :deep(.sale-card__dropdown) {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
}

.sale-card__actions :deep(.sale-card__menu-button) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    padding: 0;
    color: #2457d6;
    background: #f4f7ff;
    border: 1px solid #dfe7fb;
    border-radius: 10px;
    box-shadow: none;
    cursor: pointer;
    transition: all .2s ease;
}

.sale-card__actions :deep(.sale-card__menu-button:hover),
.sale-card__actions :deep(.sale-card__menu-button:focus-visible) {
    color: #173b91;
    background: #eaf0ff;
    border-color: #c5d4fa;
}

.sale-card__actions :deep(.sale-card__dropdown .dropdown-menu) {
    z-index: 1080;
    min-width: 220px;
    max-width: min(280px, calc(100vw - 32px));
    padding: 7px;
    border: 1px solid #e5eaf2;
    border-radius: 12px;
    box-shadow: 0 12px 32px rgba(23, 35, 59, .16);
}

.sale-card__actions :deep(.sale-card__dropdown .dropdown-item) {
    padding: 9px 11px;
    border-radius: 8px;
    font-size: 13px;
    white-space: normal;
}

.sale-card__actions :deep(.sale-card__dropdown .dropdown-divider) {
    margin: 6px 4px;
}

/* Тип расчёта */
.sale-card__payment,
.sale-card__id {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 27px;
    padding: 5px 9px;
    border-radius: 8px;
    font-size: 12px;
    white-space: nowrap;
}

.sale-card__payment--cash {
    color: #18794e;
    background: #e7f7ef;
}

.sale-card__payment--pending {
    color: #9a6700;
    background: #fff3cd;
}

.sale-card__payment--card {
    color: #2457d6;
    background: #eaf0ff;
}

.sale-card__id {
    color: #596780;
    background: #f1f4f9;
    font-weight: 700;
}

/* Статус */
.sale-card__status {
    display: inline-flex;
    flex: 0 1 auto;
    align-items: center;
    gap: 7px;
    min-width: 0;
    padding: 7px 10px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sale-card__status-dot {
    flex: 0 0 7px;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
}

.status--planned {
    color: #ffffff;
    background: #CDDC39;
}

.status--pending {
    color: #916000;
    background: #fff2cc;
}

.status--assigned {
    color: #176b9b;
    background: #e3f4ff;
}

.status--delivered {
    color: #2457d6;
    background: #e9efff;
}

.status--completed {
    color: #18794e;
    background: #e4f7ed;
}

.status--rejected {
    color: #bd293b;
    background: #ffeaed;
}

.status--default {
    color: #596780;
    background: #eef1f6;
}

/* Название сделки */
.sale-card__title {
    margin: 10px 0 0;
    font-size: 16px;
    line-height: 1.4;
    font-weight: 750;
    overflow-wrap: anywhere;
}

.sale-card__description {
    margin: 14px 0 0;
    padding: 12px 14px;
    color: #596780;
    background: #f7f9fc;
    border-radius: 10px;
    font-size: 13px;
    line-height: 1.55;
    overflow-wrap: anywhere;
}

/* Детали */
.sale-card__details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 18px;
    margin-top: 16px;
}

.sale-card__detail {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}

.sale-card__detail-icon {
    display: flex;
    flex: 0 0 36px;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    font-size: 14px;
}

.sale-card__detail-icon--blue {
    color: #2457d6;
    background: #eaf0ff;
}

.sale-card__detail-icon--violet {
    color: #7651c8;
    background: #f0eaff;
}

.sale-card__detail-icon--green {
    color: #168252;
    background: #e4f7ed;
}

.sale-card__detail-icon--orange {
    color: #b66a10;
    background: #fff1dc;
}

.sale-card__detail-content {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.sale-card__label {
    color: var(--sale-muted);
    font-size: 11px;
    line-height: 1.3;
}

.sale-card__detail strong {
    color: var(--sale-text);
    font-size: 13px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

/* Предупреждение */
.sale-card__warning {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    margin-top: 16px;
    padding: 11px 13px;
    color: #a52b3b;
    background: #fff0f1;
    border: 1px solid #ffd9de;
    border-radius: 11px;
    font-size: 12px;
    line-height: 1.45;
}

.sale-card__warning > i {
    margin-top: 2px;
}

/* Нижняя строка с комментариями */
.sale-card__footer {
    display: flex;
    justify-content: flex-end;
    margin-top: 16px;
    padding-top: 11px;
    border-top: 1px solid #edf0f5;
}

.sale-card__comments {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 10px;
    color: #596780;
    background: #f5f7fb;
    border: 1px solid #e5eaf2;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
    transition: color .2s ease, background .2s ease, border-color .2s ease;
}

.sale-card__comments i {
    color: #2457d6;
    font-size: 13px;
}

.sale-card__comments:hover,
.sale-card__comments:focus-visible {
    color: #173b91;
    background: #eaf0ff;
    border-color: #c5d4fa;
    outline: none;
}

/* Мобильная версия */
@media (max-width: 576px) {
    .sale-card__planned-strip {
        align-items: stretch;
        gap: 7px;
        padding: 9px;
    }

    .sale-card__planned-main {
        flex-wrap: wrap;
        gap: 6px;
    }

    .sale-card__planned-title {
        flex: 1 1 100%;
        order: 3;
        white-space: normal;
    }

    .sale-card__planned-date {
        font-size: 10px;
    }

    .sale-card__planned-actions {
        align-self: center;
        gap: 4px;
    }

    .sale-card__planned-actions .sale-card__actions {
        flex-basis: 32px;
        width: 32px;
        height: 32px;
    }

    .sale-card__expand-button {
        width: 32px;
        min-width: 32px;
        height: 32px;
        padding: 0;
    }

    .sale-card__collapse-button {
        min-width: 32px;
        height: 30px;
        padding: 0 8px;
    }

    .sale-card__header {
        flex-direction: row;
        align-items: center;
        gap: 8px;
    }

    .sale-card__header-left {
        min-width: 0;
    }

    .sale-card__badges {
        gap: 5px;
    }

    .sale-card__payment,
    .sale-card__id {
        min-height: 25px;
        padding: 4px 7px;
        font-size: 11px;
    }

    .sale-card__status {
        padding: 6px 8px;
        font-size: 10px;
    }

    .sale-card__actions {
        flex-basis: 36px;
        width: 36px;
        height: 36px;
    }

    .sale-card__actions :deep(.sale-card__menu-button) {
        width: 34px;
        height: 34px;
    }

    .sale-card__title {
        font-size: 15px;
    }

    .sale-card__actions :deep(.sale-card__dropdown .dropdown-menu) {
        max-width: calc(100vw - 48px);
    }

    .sale-card__details {
        grid-template-columns: minmax(0, 1fr);
        gap: 13px;
    }
}


/* Меню располагается в общем верхнем ряду, а не поверх карточки */
.sale-card__header {
    display: flex;
    flex-flow: row nowrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.sale-card__header-left {
    flex: 1 1 auto;
    min-width: 0;
}

.sale-card__actions {
    position: relative;
    inset: auto;
    transform: none;
    display: inline-flex;
    flex: 0 0 40px;
    align-self: center;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    margin: 0 0 0 auto;
}

.sale-card__actions :deep(.sale-card__dropdown) {
    position: relative;
    inset: auto;
    transform: none;
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    margin: 0;
}

.sale-card__actions :deep(.sale-card__menu-button) {
    position: relative;
    inset: auto;
    transform: none;
    flex: 0 0 36px;
    margin: 0;
}

/* В компактной планируемой карточке меню стоит в одном ряду с кнопкой раскрытия */
.sale-card__planned-actions {
    display: inline-flex;
    flex-flow: row nowrap;
    align-items: center;
    align-self: center;
    justify-content: flex-end;
    margin: 0;
}

.sale-card__planned-actions .sale-card__actions {
    position: relative;
    inset: auto;
    transform: none;
    flex: 0 0 36px;
    width: 36px;
    height: 36px;
    margin: 0;
}

@media (max-width: 575px) {
    .sale-card__header {
        align-items: center;
    }

    .sale-card__actions {
        align-self: center;
        flex-basis: 36px;
        width: 36px;
        height: 36px;
    }
}

</style>
