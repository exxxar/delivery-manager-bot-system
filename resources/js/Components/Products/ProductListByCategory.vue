<template>
    <div class="categories-page">
        <!-- Заголовок -->
        <div class="categories-heading mb-4">
            <div>
                <div class="categories-eyebrow">КАТАЛОГ</div>
                <h3 class="categories-title">Категории товаров</h3>
                <p class="categories-subtitle">
                    Товары, сгруппированные по категориям
                </p>
            </div>

            <div class="categories-total" v-if="productCategoryStore.items.length">
                <i class="fa-solid fa-layer-group"></i>
                <span>{{ productCategoryStore.items.length }} категорий</span>
            </div>
        </div>

        <!-- Список категорий -->
        <div
            v-for="category in productCategoryStore.items"
            :key="category.id"
            class="category-card mb-3"
        >
            <!-- Шапка категории -->
            <div class="category-card__header">
                <div class="category-main">
                    <div class="category-icon">
                        <i class="fa-solid fa-folder-open"></i>
                    </div>

                    <div class="category-info">
                        <h5 class="category-name">
                            {{ category.name }}
                        </h5>

                        <div class="category-meta">
                            <span>
                                <i class="fa-solid fa-box"></i>
                                {{ category.products_count || 0 }} товаров
                            </span>
                        </div>
                    </div>
                </div>

                <div class="category-count-badge">
                    {{ category.products_count || 0 }}
                </div>
            </div>

            <!-- Описание -->
            <div
                v-if="category.description"
                class="category-description"
            >
                <i class="fa-regular fa-file-lines"></i>
                <span>{{ category.description }}</span>
            </div>

            <!-- Список товаров -->
            <div class="category-products">
                <div class="category-products__heading">
                    <span>Товары категории</span>

                    <span class="category-products__count">
                        {{ category.products?.length || 0 }}
                        / {{ category.products_count || 0 }}
                    </span>
                </div>

                <div
                    v-if="category.products?.length"
                    class="product-list"
                >
                    <div
                        v-for="product in category.products"
                        :key="product.id"
                        class="product-row"
                        @click="openView(product)"
                    >
                        <div class="product-row__icon">
                            <i class="fa-solid fa-box-open"></i>
                        </div>

                        <div class="product-row__content">
                            <div class="product-row__name">
                                {{ product.name }}
                            </div>

                            <div
                                v-if="product.supplier?.name"
                                class="product-row__supplier"
                            >
                                <i class="fa-solid fa-truck-field"></i>
                                {{ product.supplier.name }}
                            </div>
                        </div>

                        <div class="product-row__action">
                            <i class="fa-solid fa-chevron-right"></i>
                        </div>
                    </div>
                </div>

                <div
                    v-else
                    class="category-products__empty"
                >
                    <i class="fa-regular fa-folder-open"></i>
                    <span>В этой категории пока нет товаров</span>
                </div>

                <!-- Загрузить ещё -->
                <div
                    v-if="category.products?.length < category.products_count"
                    class="category-load-more"
                >
                    <button
                        class="btn-load-more"
                        @click="loadMore(category.id)"
                    >
                        <i class="fa-solid fa-plus"></i>
                        Загрузить ещё товары
                    </button>
                </div>
            </div>
        </div>

        <!-- Пустой список -->
        <div
            v-if="productCategoryStore.items.length === 0"
            class="categories-empty"
        >
            <div class="categories-empty__icon">
                <i class="fa-solid fa-layer-group"></i>
            </div>

            <h5>Категорий пока нет</h5>
            <p>
                Здесь появятся категории и связанные с ними товары.
            </p>
        </div>

        <!-- Пагинация -->
        <div
            v-if="productCategoryStore.items.length && productCategoryStore.pagination"
            class="categories-pagination"
        >
            <Pagination
                :pagination="productCategoryStore.pagination"
                @page-changed="fetchDataByUrl"
            />
        </div>

        <!-- Модальное окно товара -->
        <div
            class="modal fade"
            id="viewProductModal"
            tabindex="-1"
            aria-hidden="true"
        >
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content product-modal">
                    <div class="modal-header product-modal__header">
                        <div>
                            <div class="product-modal__eyebrow">
                                ИНФОРМАЦИЯ
                            </div>
                            <h5 class="modal-title">Карточка товара</h5>
                        </div>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Закрыть"
                        ></button>
                    </div>

                    <div class="modal-body product-modal__body">
                        <ProductCard
                            v-if="selectedProduct"
                            :product="selectedProduct"
                            @close="closeEdit"
                            @edit="openEdit"
                        />
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { useProductCategoriesStore } from "@/stores/product-categories";
import ProductCard from "@/Components/Products/ProductCard.vue";
import Pagination from "@/Components/Pagination.vue";

export default {
    name: "Categories",

    components: {
        ProductCard,
        Pagination,
    },

    data() {
        return {
            productCategoryStore: useProductCategoriesStore(),
            selectedProduct: null,
            pageMap: {},
        };
    },

    mounted() {
        this.fetchProductsByCategory();
    },

    methods: {
        async fetchDataByUrl(url) {
            await this.productCategoryStore.fetchByUrl(url);
        },

        async fetchProductsByCategory() {
            await this.productCategoryStore.fetchProductsByCategory();
        },

        openView(product) {
            this.selectedProduct = product;

            const modalElement = document.getElementById("viewProductModal");

            bootstrap.Modal.getOrCreateInstance(modalElement).show();
        },

        async loadMore(categoryId) {
            if (!this.pageMap[categoryId]) {
                this.pageMap[categoryId] = 1;
            }

            this.pageMap[categoryId]++;

            await this.productCategoryStore.loadMoreProductsInCategory(
                categoryId,
                this.pageMap[categoryId]
            );
        },

        closeEdit() {
            const modalElement = document.getElementById("viewProductModal");
            bootstrap.Modal.getInstance(modalElement)?.hide();
        },

        openEdit(product) {
            this.$emit("edit-product", product);

            const modalElement = document.getElementById("viewProductModal");
            bootstrap.Modal.getInstance(modalElement)?.hide();
        },
    },
};
</script>

<style scoped>
.categories-page {
    --category-accent: #4f7cff;
    --category-accent-soft: rgba(79, 124, 255, .10);
    --category-border: var(--bs-border-color, #e5e9f0);
    --category-muted: var(--bs-secondary-color, #7d8798);

    color: var(--bs-body-color);
}

/* Заголовок */
.categories-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.categories-eyebrow {
    color: var(--category-accent);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.8px;
    margin-bottom: 5px;
}

.categories-title {
    font-size: 25px;
    font-weight: 750;
    letter-spacing: -.7px;
    margin: 0;
}

.categories-subtitle {
    color: var(--category-muted);
    font-size: 13px;
    margin: 6px 0 0;
}

.categories-total {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 10px 15px;
    border: 1px solid var(--category-border);
    border-radius: 12px;
    color: var(--category-muted);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

/* Карточка категории */
.category-card {
    overflow: hidden;
    border: 1px solid var(--category-border);
    border-radius: 16px;
    background: var(--bs-body-bg, #fff);
    transition: border-color .2s ease, box-shadow .2s ease;
}

.category-card:hover {
    border-color: rgba(79, 124, 255, .4);
    box-shadow: 0 8px 25px rgba(20, 35, 65, .055);
}

.category-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 19px 21px;
}

.category-main {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}

.category-icon {
    width: 45px;
    height: 45px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: var(--category-accent-soft);
    color: var(--category-accent);
    font-size: 17px;
}

.category-info {
    min-width: 0;
}

.category-name {
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 6px;
    overflow-wrap: anywhere;
}

.category-meta {
    color: var(--category-muted);
    font-size: 11px;
}

.category-meta span {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.category-count-badge {
    min-width: 38px;
    height: 34px;
    padding: 0 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: var(--category-accent-soft);
    color: var(--category-accent);
    font-size: 13px;
    font-weight: 800;
}

/* Описание категории */
.category-description {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    padding: 0 21px 17px 80px;
    color: var(--category-muted);
    font-size: 12px;
    line-height: 1.5;
}

.category-description i {
    margin-top: 2px;
    color: var(--category-accent);
}

/* Товары */
.category-products {
    border-top: 1px solid var(--category-border);
    background: var(--bs-tertiary-bg, rgba(128, 128, 128, .035));
    padding: 15px 21px 18px;
}

.category-products__heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 11px;
    color: var(--bs-body-color);
    font-size: 12px;
    font-weight: 700;
}

.category-products__count {
    color: var(--category-muted);
    font-size: 11px;
    font-weight: 600;
}

.product-list {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.product-row {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 12px;
    border: 1px solid transparent;
    border-radius: 10px;
    background: var(--bs-body-bg, #fff);
    cursor: pointer;
    transition: border-color .2s ease, transform .2s ease, background .2s ease;
}

.product-row:hover {
    border-color: rgba(79, 124, 255, .35);
    background: var(--category-accent-soft);
    transform: translateX(2px);
}

.product-row__icon {
    width: 32px;
    height: 32px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: var(--bs-tertiary-bg, #f3f5f8);
    color: var(--category-muted);
    font-size: 13px;
}

.product-row__content {
    flex: 1;
    min-width: 0;
}

.product-row__name {
    color: var(--bs-body-color);
    font-size: 12px;
    font-weight: 650;
    overflow-wrap: anywhere;
}

.product-row__supplier {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 5px;
    padding: 3px 8px;
    border-radius: 6px;
    background: rgba(25, 135, 84, .10);
    color: #198754;
    font-size: 10px;
    font-weight: 650;
}

.product-row__action {
    color: var(--category-muted);
    font-size: 11px;
    transition: color .2s ease;
}

.product-row:hover .product-row__action {
    color: var(--category-accent);
}

.category-products__empty {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 14px;
    border: 1px dashed var(--category-border);
    border-radius: 10px;
    color: var(--category-muted);
    font-size: 12px;
}

/* Загрузить ещё */
.category-load-more {
    display: flex;
    justify-content: center;
    margin-top: 13px;
}

.btn-load-more {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 9px 16px;
    border: 1px solid rgba(79, 124, 255, .35);
    border-radius: 9px;
    background: var(--category-accent-soft);
    color: var(--category-accent);
    font-size: 11px;
    font-weight: 700;
    transition: all .2s ease;
}

.btn-load-more:hover {
    border-color: var(--category-accent);
    background: var(--category-accent);
    color: #fff;
}

/* Пустое состояние */
.categories-empty {
    padding: 55px 20px;
    border: 1px dashed var(--category-border);
    border-radius: 16px;
    text-align: center;
}

.categories-empty__icon {
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 15px;
    border-radius: 18px;
    background: var(--category-accent-soft);
    color: var(--category-accent);
    font-size: 23px;
}

.categories-empty h5 {
    font-size: 15px;
    font-weight: 700;
    margin-bottom: 7px;
}

.categories-empty p {
    color: var(--category-muted);
    font-size: 12px;
    margin: 0;
}

/* Пагинация */
.categories-pagination {
    display: flex;
    justify-content: center;
    margin-top: 22px;
}

/* Модальное окно */
.product-modal {
    overflow: hidden;
    border: 1px solid var(--category-border);
    border-radius: 16px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
}

.product-modal__header {
    padding: 19px 22px;
    border-bottom: 1px solid var(--category-border);
}

.product-modal__eyebrow {
    margin-bottom: 4px;
    color: var(--category-accent);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.product-modal .modal-title {
    font-size: 17px;
    font-weight: 750;
}

.product-modal__body {
    padding: 22px;
}

/* Адаптивность */
@media (max-width: 576px) {
    .categories-heading {
        align-items: flex-start;
    }

    .categories-title {
        font-size: 21px;
    }

    .categories-total {
        padding: 8px 10px;
        font-size: 10px;
    }

    .category-card__header {
        padding: 15px;
    }

    .category-description {
        padding: 0 15px 15px;
    }

    .category-products {
        padding: 13px 15px 15px;
    }

    .category-icon {
        width: 39px;
        height: 39px;
    }

    .category-name {
        font-size: 14px;
    }

    .product-modal__body {
        padding: 14px;
    }
}
</style>

