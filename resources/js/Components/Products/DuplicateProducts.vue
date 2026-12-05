<template>
    <section class="duplicate-panel">
        <div class="duplicate-panel-header">
            <div class="duplicate-info">
                <div class="duplicate-icon">
                    <i class="fa-solid fa-clone"></i>
                </div>

                <div>
                    <div class="duplicate-title">Проверка каталога на дубли</div>
                    <div class="duplicate-description">
                        Найдём товары с одинаковым названием и поставщиком
                    </div>
                </div>
            </div>

            <button
                type="button"
                class="btn duplicate-search-button"
                :disabled="loading"
                @click="findDuplicates"
            >
                <span v-if="loading" class="spinner-border spinner-border-sm me-2"></span>
                <i v-else class="fa-solid fa-magnifying-glass me-2"></i>
                {{ loading ? 'Проверяем...' : searched ? 'Проверить повторно' : 'Найти дубли' }}
            </button>
        </div>

        <div v-if="error" class="duplicate-error">
            <i class="fa-solid fa-circle-exclamation me-2"></i>
            {{ error }}
        </div>

        <transition name="duplicate-fade">
            <div v-if="searched && !loading && !error" class="duplicate-results">
                <div v-if="groups.length" class="duplicate-summary">
                    <div class="duplicate-summary-text">
                        <i class="fa-solid fa-triangle-exclamation me-2"></i>
                        Найдены совпадения
                    </div>

                    <div class="duplicate-counters">
                        <span>
                            <strong>{{ totalGroups }}</strong>
                            групп
                        </span>
                        <span>
                            <strong>{{ totalProducts }}</strong>
                            товаров
                        </span>
                    </div>
                </div>

                <div v-if="groups.length" class="duplicate-groups">
                    <article
                        v-for="(group, index) in groups"
                        :key="`${group.name}-${group.supplier_id ?? 'none'}-${index}`"
                        class="duplicate-group"
                    >
                        <div class="duplicate-group-heading">
                            <div class="duplicate-group-product">
                                <span class="duplicate-product-icon">
                                    <i class="fa-solid fa-box"></i>
                                </span>

                                <div>
                                    <div class="duplicate-product-name">
                                        {{ group.name || 'Без названия' }}
                                    </div>
                                    <div class="duplicate-supplier">
                                        <i class="fa-solid fa-truck-fast me-1"></i>
                                        {{ group.supplier_name }}
                                    </div>
                                </div>
                            </div>

                            <span class="duplicate-count-badge">
                                {{ group.products_count }} товара
                            </span>
                        </div>

                        <div class="duplicate-product-list">
                            <div
                                v-for="product in group.products"
                                :key="product.id"
                                class="duplicate-product-row"
                            >
                                <div class="duplicate-product-main">
                                    <span class="duplicate-product-id">
                                        #{{ product.id }}
                                    </span>

                                    <span class="duplicate-product-row-name">
                                        {{ product.name }}
                                    </span>
                                </div>

                                <div class="duplicate-product-stats">
                                    <span class="duplicate-sales">
                                        <i class="fa-solid fa-handshake me-1"></i>
                                        {{ product.sales_count }}
                                        {{ pluralize(product.sales_count, ['сделка', 'сделки', 'сделок']) }}
                                    </span>

                                    <span v-if="product.price !== null" class="duplicate-price">
                                        {{ product.price }} ₽
                                    </span>

                                    <button
                                        v-if="canDelete"
                                        type="button"
                                        class="duplicate-delete-button"
                                        :disabled="product.sales_count > 0 || deletingId === product.id"
                                        :title="product.sales_count > 0
        ? 'Нельзя удалить: товар участвует в сделках'
        : 'Удалить товар'"
                                        @click="deleteProduct(product, group)"
                                    >
    <span
        v-if="deletingId === product.id"
        class="spinner-border spinner-border-sm"
    ></span>
                                        <i v-else class="fa-regular fa-trash-can"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>

                <div v-else class="duplicate-empty">
                    <div class="duplicate-empty-icon">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <div class="duplicate-empty-title">Дубли не найдены</div>
                    <div class="duplicate-empty-description">
                        В каталоге нет товаров с одинаковым названием и поставщиком.
                    </div>
                </div>
            </div>
        </transition>
    </section>
</template>

<script>
import axios from 'axios'

export default {
    name: 'DuplicateProducts',
    props: {
        canDelete: {
            type: Boolean,
            default: false,
        },
    },
    data() {
        return {
            loading: false,
            searched: false,
            error: null,
            groups: [],
            totalGroups: 0,
            totalProducts: 0,
            deletingId: null,
        }
    },

    methods: {
        async deleteProduct(product, group) {
            if (product.sales_count > 0 || this.deletingId) return

            const confirmed = window.confirm(
                `Удалить товар «${product.name}» (#${product.id})?`
            )

            if (!confirmed) return

            this.deletingId = product.id

            try {
                await axios.delete(`/api/v1/products/${product.id}/duplicates`)

                // Удаляем товар из текущего результата
                group.products = group.products.filter(
                    item => item.id !== product.id
                )

                group.products_count = group.products.length
                this.totalProducts = Math.max(0, this.totalProducts - 1)

                // Если в группе остался один товар, она больше не является дублем
                if (group.products.length < 2) {
                    this.groups = this.groups.filter(item => item !== group)
                    this.totalGroups = this.groups.length
                    this.totalProducts = this.groups.reduce(
                        (sum, item) => sum + item.products_count,
                        0
                    )
                }
            } catch (error) {
                alert(
                    error.response?.data?.message
                    || 'Не удалось удалить товар.'
                )
            } finally {
                this.deletingId = null
            }
        },
        async findDuplicates() {
            if (this.loading) return

            this.loading = true
            this.error = null

            try {
                const response = await axios.get(
                    '/api/products/duplicates',
                    {
                        withCredentials: true,
                        headers: {
                            Accept: 'application/json',
                        },
                    }
                )

                const data = response.data

                this.groups = data.groups || []
                this.totalGroups = data.total_groups || 0
                this.totalProducts = data.total_products || 0
                this.searched = true
            } catch (error) {
                console.error('Ошибка поиска дублей товаров:', error)

                this.error = error.response?.data?.message
                    || 'Не удалось выполнить поиск дублей. Попробуйте ещё раз.'
            } finally {
                this.loading = false
            }
        },

        pluralize(number, words) {
            const n = Math.abs(number) % 100
            const last = n % 10

            if (n > 10 && n < 20) return words[2]
            if (last > 1 && last < 5) return words[1]
            if (last === 1) return words[0]

            return words[2]
        },
    },
}
</script>

<style scoped>
.duplicate-panel {
    --duplicate-blue: #2463eb;
    --duplicate-muted: var(--bs-secondary-color);
    margin-bottom: 16px;
    padding: 17px 19px;
    color: var(--bs-body-color);
    background: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 16px;
    box-shadow: 0 7px 22px rgba(23, 43, 77, .045);
}

.duplicate-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.duplicate-info {
    display: flex;
    align-items: center;
    gap: 13px;
    min-width: 0;
}

.duplicate-icon {
    display: grid;
    place-items: center;
    flex: 0 0 44px;
    height: 44px;
    color: #2463eb;
    background: rgba(36, 99, 235, .10);
    border-radius: 13px;
    font-size: 1.15rem;
}

.duplicate-title {
    font-size: .96rem;
    font-weight: 800;
}

.duplicate-description {
    margin-top: 3px;
    color: var(--duplicate-muted);
    font-size: .82rem;
}

.duplicate-search-button {
    flex-shrink: 0;
    min-height: 42px;
    padding: 0 16px;
    color: #fff;
    background: #2463eb;
    border: 1px solid #2463eb;
    border-radius: 11px;
    font-size: .86rem;
    font-weight: 700;
}

.duplicate-search-button:hover {
    color: #fff;
    background: #174fc7;
    border-color: #174fc7;
}

.duplicate-search-button:disabled {
    opacity: .7;
}

.duplicate-results {
    margin-top: 17px;
    padding-top: 15px;
    border-top: 1px solid var(--bs-border-color);
}

.duplicate-summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 13px;
}

.duplicate-summary-text {
    color: #c47a16;
    font-size: .88rem;
    font-weight: 750;
}

.duplicate-counters {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.duplicate-counters span {
    padding: 5px 10px;
    color: var(--bs-secondary-color);
    background: var(--bs-tertiary-bg);
    border-radius: 8px;
    font-size: .76rem;
}

.duplicate-counters strong {
    color: var(--bs-body-color);
}

.duplicate-groups {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.duplicate-group {
    overflow: hidden;
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
}

.duplicate-group-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    background: var(--bs-tertiary-bg);
}

.duplicate-group-product {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}

.duplicate-product-icon {
    display: grid;
    place-items: center;
    flex: 0 0 34px;
    height: 34px;
    color: #2463eb;
    background: rgba(36, 99, 235, .10);
    border-radius: 10px;
}

.duplicate-product-name {
    font-size: .9rem;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.duplicate-supplier {
    margin-top: 3px;
    color: var(--duplicate-muted);
    font-size: .76rem;
}

.duplicate-count-badge {
    flex-shrink: 0;
    padding: 5px 9px;
    color: #a9680b;
    background: rgba(245, 158, 11, .13);
    border-radius: 8px;
    font-size: .75rem;
    font-weight: 750;
}

.duplicate-product-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 14px;
    border-top: 1px solid var(--bs-border-color);
}

.duplicate-product-main {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    min-width: 0;
}

.duplicate-product-id {
    padding: 3px 6px;
    color: var(--duplicate-muted);
    background: var(--bs-tertiary-bg);
    border-radius: 6px;
    font-size: .72rem;
    font-weight: 700;
}

.duplicate-product-row-name {
    font-size: .84rem;
    font-weight: 650;
    overflow-wrap: anywhere;
}

.duplicate-product-stats {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    flex-shrink: 0;
}

.duplicate-sales {
    color: var(--bs-secondary-color);
    font-size: .76rem;
    white-space: nowrap;
}

.duplicate-sales i {
    color: #16834a;
}

.duplicate-price {
    color: var(--bs-body-color);
    font-size: .8rem;
    font-weight: 700;
    white-space: nowrap;
}

.duplicate-empty {
    padding: 25px 15px 12px;
    text-align: center;
}

.duplicate-empty-icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    margin: 0 auto 10px;
    color: #16834a;
    background: rgba(22, 131, 74, .10);
    border-radius: 14px;
    font-size: 1.15rem;
}

.duplicate-empty-title {
    font-size: .92rem;
    font-weight: 800;
}

.duplicate-empty-description {
    margin-top: 4px;
    color: var(--duplicate-muted);
    font-size: .8rem;
}

.duplicate-error {
    margin-top: 13px;
    padding: 11px 13px;
    color: var(--bs-danger);
    background: rgba(220, 53, 69, .08);
    border: 1px solid rgba(220, 53, 69, .18);
    border-radius: 10px;
    font-size: .84rem;
}

.duplicate-fade-enter-active,
.duplicate-fade-leave-active {
    transition: opacity .2s ease, transform .2s ease;
}

.duplicate-fade-enter-from,
.duplicate-fade-leave-to {
    opacity: 0;
    transform: translateY(-5px);
}

@media (max-width: 600px) {
    .duplicate-panel {
        padding: 14px;
    }

    .duplicate-panel-header {
        align-items: stretch;
        flex-direction: column;
    }

    .duplicate-search-button {
        width: 100%;
    }

    .duplicate-summary {
        align-items: flex-start;
        flex-direction: column;
    }

    .duplicate-product-row {
        align-items: flex-start;
        flex-direction: column;
        gap: 7px;
    }

    .duplicate-product-stats {
        justify-content: flex-start;
        padding-left: 0;
    }

    .duplicate-group-heading {
        align-items: flex-start;
    }
}

.duplicate-delete-button {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    color: #dc3545;
    background: rgba(220, 53, 69, .08);
    border: 1px solid rgba(220, 53, 69, .16);
    border-radius: 9px;
    cursor: pointer;
    transition: .2s ease;
}

.duplicate-delete-button:hover:not(:disabled) {
    color: #fff;
    background: #dc3545;
    border-color: #dc3545;
}

.duplicate-delete-button:disabled {
    color: var(--bs-secondary-color);
    background: var(--bs-tertiary-bg);
    border-color: var(--bs-border-color);
    opacity: .55;
    cursor: not-allowed;
}
</style>
