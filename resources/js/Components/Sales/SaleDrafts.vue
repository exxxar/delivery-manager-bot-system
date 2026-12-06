<template>
    <section class="sale-drafts">
        <!-- Компактная плашка в форме -->
        <button
            v-if="count > 0 && !isOpen"
            type="button"
            class="drafts-banner"
            @click="openDrafts"
        >
            <span class="drafts-banner__icon">
                <i class="fa-solid fa-file-circle-exclamation"></i>
            </span>

            <span class="drafts-banner__text">
                <strong>У вас есть незавершённые сделки</strong>
                <small>Некоторые заявки остались без продолжения</small>
            </span>

            <span class="drafts-banner__count">{{ count }}</span>
            <i class="fa-solid fa-chevron-right drafts-banner__arrow"></i>
        </button>

        <!-- Список черновиков -->
        <div v-if="isOpen" class="drafts-panel">
            <div class="drafts-panel__header">
                <div class="drafts-panel__heading">
                    <div class="drafts-panel__icon">
                        <i class="fa-solid fa-folder-open"></i>
                    </div>

                    <div>
                        <h3>Незавершённые сделки</h3>
                        <p>
                            Сделки за последние 30 дней
                            <span v-if="count"> · {{ count }}</span>
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    class="drafts-close"
                    @click="closeDrafts"
                    aria-label="Закрыть список"
                >
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="drafts-toolbar">
                <div class="drafts-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Название, товар, поставщик или агент..."
                    >
                    <button
                        v-if="search"
                        type="button"
                        @click="search = ''"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <button
                    type="button"
                    class="drafts-refresh"
                    :disabled="loading"
                    @click="refresh"
                    title="Обновить список"
                >
                    <i
                        class="fa-solid fa-rotate"
                        :class="{ 'fa-spin': loading }"
                    ></i>
                </button>
            </div>

            <!-- Загрузка -->
            <div v-if="loading && drafts.length === 0" class="drafts-state">
                <span class="spinner-border spinner-border-sm"></span>
                <span>Загружаем сделки...</span>
            </div>

            <!-- Ошибка -->
            <div v-else-if="error" class="drafts-error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span>{{ error }}</span>
                <button type="button" @click="refresh">Повторить</button>
            </div>

            <!-- Пустой список -->
            <div
                v-else-if="filteredDrafts.length === 0"
                class="drafts-empty"
            >
                <i class="fa-regular fa-folder-open"></i>
                <strong>
                    {{ search ? 'Ничего не найдено' : 'Черновиков пока нет' }}
                </strong>
                <span>
                    {{ search
                    ? 'Попробуйте изменить поисковый запрос'
                    : 'Все сделки заполнены и обработаны'
                    }}
                </span>
            </div>

            <!-- Карточки -->
            <div v-else class="drafts-list">
                <div v-if="deleteError" class="draft-delete-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    {{ deleteError }}
                </div>

                <article
                    v-for="draft in filteredDrafts"
                    :key="draft.id"
                    class="draft-card"
                >
                    <div class="draft-card__top">
                        <div class="draft-card__title">
                            <span class="draft-card__id">#{{ draft.id }}</span>
                            <strong>
                                {{ draft.title || generatedTitle(draft) }}
                            </strong>
                        </div>

                        <span
                            class="draft-status"
                            :class="statusClass(draft.status)"
                        >
                            {{ statusLabel(draft.status) }}
                        </span>
                    </div>

                    <div class="draft-card__details">
                        <div v-if="draft.supplier">
                            <i class="fa-solid fa-building"></i>
                            <span>{{ draft.supplier.name }}</span>
                        </div>

                        <div v-if="draft.product">
                            <i class="fa-solid fa-box"></i>
                            <span>{{ draft.product.name }}</span>
                        </div>

                        <div v-if="draft.agent">
                            <i class="fa-solid fa-user-tie"></i>
                            <span>{{ draft.agent.name }}</span>
                        </div>

                        <div v-else-if="draft.creator">
                            <i class="fa-solid fa-user"></i>
                            <span>{{ draft.creator.name }}</span>
                        </div>

                        <div v-if="draft.quantity">
                            <i class="fa-solid fa-cubes"></i>
                            <span>Количество: {{ draft.quantity }}</span>
                        </div>
                    </div>

                    <div class="draft-card__bottom">
                        <div class="draft-card__meta">
                            <span>
                                <i class="fa-regular fa-calendar"></i>
                                {{ formatDate(draft.created_at) }}
                            </span>

                            <span
                                v-if="draft.updated_at"
                                class="draft-card__idle"
                                :class="{ 'is-old': idleDays(draft) >= 3 }"
                            >
                                <i class="fa-regular fa-clock"></i>
                                Без изменений: {{ idleLabel(draft) }}
                            </span>
                        </div>

                        <div class="draft-card__actions">
                            <strong v-if="Number(draft.total_price) > 0">
                                {{ formatMoney(draft.total_price) }}
                            </strong>

                            <div class="draft-card__buttons">
                                <button
                                    type="button"
                                    class="draft-continue"
                                    @click="selectDraft(draft)"
                                >
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    Продолжить
                                </button>

                                <button
                                    type="button"
                                    class="draft-delete"
                                    :disabled="deletingId === draft.id"
                                    @click="deleteDraft(draft)"
                                    :aria-label="`Удалить черновик #${draft.id}`"
                                    title="Удалить черновик"
                                >
                                    <i
                                        class="fa-solid"
                                        :class="deletingId === draft.id
                                            ? 'fa-spinner fa-spin'
                                            : 'fa-trash-can'"
                                    ></i>
                                    <span>{{ deletingId === draft.id ? 'Удаление...' : 'Удалить' }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </article>
            </div>

            <!-- Пагинация -->
            <button
                v-if="hasMore"
                type="button"
                class="drafts-load-more"
                :disabled="loading"
                @click="loadMore"
            >
                <i class="fa-solid fa-chevron-down me-2"></i>
                {{ loading ? 'Загрузка...' : 'Загрузить ещё' }}
            </button>
        </div>
    </section>
</template>

<script>
import axios from 'axios'

export default {
    name: 'SaleDrafts',

    emits: ['select', 'count-change'],

    props: {
        endpoint: {
            type: String,
            default: '/api/sales/drafts'
        },
        deleteEndpoint: {
            type: String,
            default: '/api/sales'
        }
    },

    data() {
        return {
            isOpen: false,
            loading: false,
            error: null,
            search: '',
            drafts: [],
            count: 0,
            page: 1,
            lastPage: 1,
            perPage: 20,
            deletingId: null,
            deleteError: null
        }
    },

    computed: {
        hasMore() {
            return this.page < this.lastPage
        },

        filteredDrafts() {
            const query = this.search.trim().toLowerCase()

            if (!query) return this.drafts

            return this.drafts.filter(draft => {
                const values = [
                    draft.id,
                    draft.title,
                    draft.description,
                    draft.supplier?.name,
                    draft.product?.name,
                    draft.agent?.name,
                    draft.creator?.name
                ]

                return values.some(value =>
                    String(value || '').toLowerCase().includes(query)
                )
            })
        }
    },

    created() {
        this.loadCount()
    },

    methods: {
        async loadCount() {
            try {
                const { data } = await axios.get(this.endpoint, {
                    params: { per_page: 1 }
                })

                this.count = Number(data.total || 0)
                this.$emit('count-change', this.count)
            } catch (e) {
                console.warn('Не удалось получить количество черновиков:', e)
            }
        },

        async openDrafts() {
            this.isOpen = true
            this.search = ''

            if (this.drafts.length === 0) {
                await this.fetchDrafts()
            }
        },

        closeDrafts() {
            this.isOpen = false
        },

        async fetchDrafts(append = false) {
            if (this.loading) return

            this.loading = true
            this.error = null

            try {
                const { data } = await axios.get(this.endpoint, {
                    params: {
                        page: this.page,
                        per_page: this.perPage
                    }
                })

                const items = data.data || []

                this.drafts = append
                    ? [...this.drafts, ...items]
                    : items

                this.count = Number(data.total || 0)
                this.page = Number(data.current_page || this.page)
                this.lastPage = Number(data.last_page || 1)

                this.$emit('count-change', this.count)
            } catch (e) {
                console.error('Ошибка загрузки черновиков:', e)

                this.error =
                    e.response?.data?.message ||
                    'Не удалось загрузить список черновиков'
            } finally {
                this.loading = false
            }
        },

        async refresh() {
            this.page = 1
            this.lastPage = 1
            this.drafts = []

            await this.fetchDrafts()
        },

        async loadMore() {
            if (!this.hasMore || this.loading) return

            this.page++
            await this.fetchDrafts(true)
        },

        selectDraft(draft) {
            this.$emit('select', draft)
            this.isOpen = false
        },

        async deleteDraft(draft) {
            if (this.deletingId !== null) return

            const confirmed = window.confirm(
                `Удалить черновик сделки #${draft.id}?\n\nЭто действие нельзя отменить.`
            )

            if (!confirmed) return

            this.deletingId = draft.id
            this.deleteError = null

            try {
                await axios.delete(`${this.deleteEndpoint}/${draft.id}`)

                this.drafts = this.drafts.filter(item => item.id !== draft.id)
                this.count = Math.max(0, this.count - 1)
                this.$emit('count-change', this.count)

                if (this.drafts.length === 0 && this.page > 1) {
                    this.page--
                    await this.fetchDrafts()
                }
            } catch (e) {
                console.error('Ошибка удаления черновика:', e)
                this.deleteError =
                    e.response?.data?.message ||
                    'Не удалось удалить черновик. Попробуйте ещё раз.'
            } finally {
                this.deletingId = null
            }
        },

        generatedTitle(draft) {
            const parts = [
                draft.product?.name,
                draft.supplier?.name
            ].filter(Boolean)

            return parts.length
                ? parts.join(' — ')
                : `Сделка #${draft.id}`
        },

        formatDate(value) {
            if (!value) return 'Дата не указана'

            return new Date(value).toLocaleDateString('ru-RU', {
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            })
        },

        formatMoney(value) {
            return new Intl.NumberFormat('ru-RU', {
                maximumFractionDigits: 2
            }).format(Number(value) || 0) + ' ₽'
        },

        idleDays(draft) {
            const date = new Date(draft.updated_at || draft.created_at)
            if (Number.isNaN(date.getTime())) return 0

            return Math.max(
                0,
                Math.floor((Date.now() - date.getTime()) / 86400000)
            )
        },

        idleLabel(draft) {
            const days = this.idleDays(draft)

            if (days === 0) return 'сегодня'
            if (days === 1) return '1 день'
            if (days < 5) return `${days} дня`

            return `${days} дн.`
        },

        statusLabel(status) {
            const labels = {
                pending: 'Ожидает',
                assigned: 'Назначено',
                delivered: 'Доставляется',
                completed: 'Завершено',
                rejected: 'Отклонено'
            }

            return labels[status] || status || 'Черновик'
        },

        statusClass(status) {
            return {
                pending: 'status-pending',
                assigned: 'status-assigned',
                delivered: 'status-delivered',
                completed: 'status-completed',
                rejected: 'status-rejected'
            }[status] || 'status-default'
        }
    }
}
</script>

<style scoped>
.sale-drafts {
    width: 100%;
    margin-bottom: 18px;
    color: var(--bs-body-color);
}

/* Баннер */
.drafts-banner {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 14px 16px;
    text-align: left;
    border: 1px solid rgba(220, 53, 69, .28);
    border-radius: 14px;
    background: rgba(220, 53, 69, .075);
    color: var(--bs-body-color);
    transition: .2s ease;
}

.drafts-banner:hover {
    border-color: rgba(220, 53, 69, .55);
    background: rgba(220, 53, 69, .12);
    transform: translateY(-1px);
}

.drafts-banner__icon {
    display: grid;
    place-items: center;
    flex: 0 0 42px;
    height: 42px;
    border-radius: 12px;
    color: #dc3545;
    background: rgba(220, 53, 69, .12);
    font-size: 19px;
}

.drafts-banner__text {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.drafts-banner__text strong {
    font-size: 13px;
    font-weight: 800;
}

.drafts-banner__text small {
    color: var(--bs-secondary-color);
    font-size: 11px;
}

.drafts-banner__count {
    display: grid;
    place-items: center;
    min-width: 30px;
    height: 30px;
    padding: 0 8px;
    border-radius: 9px;
    background: #dc3545;
    color: #fff;
    font-size: 13px;
    font-weight: 800;
}

.drafts-banner__arrow {
    color: var(--bs-secondary-color);
    font-size: 12px;
}

/* Панель */
.drafts-panel {
    overflow: hidden;
    border: 1px solid var(--bs-border-color);
    border-radius: 16px;
    background: var(--bs-body-bg);
    box-shadow: 0 8px 26px rgba(0, 0, 0, .055);
}

.drafts-panel__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 17px 18px;
    border-bottom: 1px solid var(--bs-border-color);
}

.drafts-panel__heading {
    display: flex;
    align-items: center;
    gap: 12px;
}

.drafts-panel__icon {
    display: grid;
    place-items: center;
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    border-radius: 12px;
    color: #dc3545;
    background: rgba(220, 53, 69, .1);
    font-size: 18px;
}

.drafts-panel__header h3 {
    margin: 0;
    font-size: 15px;
    font-weight: 800;
}

.drafts-panel__header p {
    margin: 4px 0 0;
    color: var(--bs-secondary-color);
    font-size: 11px;
}

.drafts-close,
.drafts-refresh,
.drafts-search button {
    display: grid;
    place-items: center;
    flex: 0 0 36px;
    width: 36px;
    height: 36px;
    border: 1px solid var(--bs-border-color);
    border-radius: 10px;
    background: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
}

.drafts-close:hover,
.drafts-refresh:hover {
    color: var(--bs-body-color);
    border-color: var(--bs-secondary-color);
}

.drafts-toolbar {
    display: flex;
    gap: 9px;
    padding: 13px 16px;
    border-bottom: 1px solid var(--bs-border-color);
}

.drafts-search {
    display: flex;
    align-items: center;
    gap: 9px;
    flex: 1;
    min-width: 0;
    padding: 0 10px;
    border: 1px solid var(--bs-border-color);
    border-radius: 10px;
    background: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
}

.drafts-search input {
    width: 100%;
    min-width: 0;
    height: 38px;
    border: 0;
    outline: 0;
    background: transparent;
    color: var(--bs-body-color);
    font-size: 12px;
}

.drafts-search input::placeholder {
    color: var(--bs-secondary-color);
}

.drafts-search button {
    width: 26px;
    height: 26px;
    flex-basis: 26px;
    border: 0;
    background: transparent;
}

/* Карточки */
.drafts-list {
    display: grid;
    gap: 10px;
    padding: 13px;
}

.draft-card {
    padding: 14px;
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
    background: var(--bs-tertiary-bg);
    transition: border-color .2s ease, transform .2s ease;
}

.draft-card:hover {
    border-color: rgba(36, 87, 214, .4);
    transform: translateY(-1px);
}

.draft-card__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
}

.draft-card__title {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    min-width: 0;
}

.draft-card__title strong {
    font-size: 13px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.draft-card__id {
    flex: 0 0 auto;
    color: var(--bs-secondary-color);
    font-size: 11px;
    font-weight: 700;
}

.draft-status {
    flex: 0 0 auto;
    padding: 5px 8px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 800;
}

.status-pending {
    color: #946200;
    background: rgba(255, 193, 7, .15);
}

.status-assigned {
    color: #2457d6;
    background: rgba(36, 87, 214, .12);
}

.status-delivered {
    color: #087990;
    background: rgba(13, 202, 240, .13);
}

.status-completed {
    color: #198754;
    background: rgba(25, 135, 84, .13);
}

.status-rejected {
    color: #dc3545;
    background: rgba(220, 53, 69, .12);
}

.status-default {
    color: var(--bs-secondary-color);
    background: var(--bs-secondary-bg);
}

.draft-card__details {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 16px;
    margin-top: 12px;
}

.draft-card__details > div {
    display: flex;
    align-items: center;
    gap: 6px;
    color: var(--bs-secondary-color);
    font-size: 11px;
}

.draft-card__details i {
    color: var(--bs-secondary-color);
}

.draft-card__bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 13px;
    padding-top: 11px;
    border-top: 1px solid var(--bs-border-color);
}

.draft-card__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 7px 13px;
}

.draft-card__meta span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: var(--bs-secondary-color);
    font-size: 10px;
}

.draft-card__idle.is-old {
    color: #dc3545;
    font-weight: 700;
}

.draft-card__actions {
    display: flex;
    align-items: center;
    gap: 12px;
}

.draft-card__buttons {
    display: flex;
    align-items: center;
    gap: 7px;
}

.draft-card__actions > strong {
    font-size: 12px;
    font-weight: 800;
}

.draft-continue {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 12px;
    border: 0;
    border-radius: 9px;
    background: #2457d6;
    color: #fff;
    font-size: 11px;
    font-weight: 800;
    transition: .2s ease;
}

.draft-continue:hover {
    background: #173b91;
    transform: translateY(-1px);
}

.draft-delete {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 36px;
    padding: 8px 11px;
    border: 1px solid rgba(220, 53, 69, .3);
    border-radius: 9px;
    background: rgba(220, 53, 69, .07);
    color: #dc3545;
    font-size: 11px;
    font-weight: 800;
    transition: .2s ease;
}

.draft-delete:hover:not(:disabled) {
    border-color: #dc3545;
    background: rgba(220, 53, 69, .14);
}

.draft-delete:disabled {
    cursor: wait;
    opacity: .65;
}

.draft-delete-error {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 10px;
    padding: 10px 12px;
    border: 1px solid rgba(220, 53, 69, .25);
    border-radius: 9px;
    background: rgba(220, 53, 69, .07);
    color: #dc3545;
    font-size: 11px;
}

.drafts-load-more {
    display: block;
    width: calc(100% - 26px);
    margin: 0 13px 13px;
    padding: 11px;
    border: 1px dashed var(--bs-border-color);
    border-radius: 10px;
    background: transparent;
    color: var(--bs-secondary-color);
    font-size: 12px;
    font-weight: 700;
}

.drafts-load-more:hover:not(:disabled) {
    border-color: #2457d6;
    color: #2457d6;
}

.drafts-state,
.drafts-empty,
.drafts-error {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 35px 15px;
    color: var(--bs-secondary-color);
    text-align: center;
    font-size: 12px;
}

.drafts-empty > i {
    font-size: 30px;
    opacity: .5;
}

.drafts-empty strong {
    color: var(--bs-body-color);
    font-size: 13px;
}

.drafts-error {
    color: #dc3545;
}

.drafts-error > i {
    font-size: 24px;
}

.drafts-error button {
    padding: 7px 12px;
    border: 1px solid rgba(220, 53, 69, .35);
    border-radius: 8px;
    background: transparent;
    color: #dc3545;
    font-size: 11px;
    font-weight: 700;
}

@media (max-width: 575px) {
    .drafts-banner {
        gap: 9px;
        padding: 12px;
    }

    .drafts-banner__icon {
        flex-basis: 36px;
        height: 36px;
    }

    .drafts-banner__text strong {
        font-size: 11px;
    }

    .drafts-banner__text small {
        font-size: 10px;
    }

    .draft-card__top {
        flex-wrap: wrap;
    }

    .draft-card__bottom {
        align-items: flex-start;
        flex-direction: column;
    }

    .draft-card__actions {
        width: 100%;
        justify-content: space-between;
    }

    .draft-card__buttons {
        margin-left: auto;
    }

    .draft-delete span {
        display: none;
    }

    .draft-delete {
        width: 36px;
        padding: 8px;
    }
}
</style>
