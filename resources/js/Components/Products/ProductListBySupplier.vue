```vue
<template>
    <div class="suppliers-page">
        <!-- Заголовок -->
        <div class="suppliers-heading mb-4">
            <div>
                <div class="suppliers-eyebrow">КАТАЛОГ</div>
                <h3 class="suppliers-title">Поставщики</h3>
                <p class="suppliers-subtitle">
                    Список поставщиков и доступных товарных позиций
                </p>
            </div>

            <div class="suppliers-total" v-if="supplierStore.items.length">
                <i class="fa-solid fa-boxes-stacked"></i>
                <span>{{ supplierStore.items.length }} поставщиков</span>
            </div>
        </div>

        <!-- Список поставщиков -->
        <div
            v-for="supplier in supplierStore.items"
            :key="supplier.id"
            class="supplier-card mb-3"
        >
            <!-- Шапка карточки -->
            <div class="supplier-card__header">
                <div class="supplier-main">
                    <div class="supplier-icon">
                        <i class="fa-solid fa-building"></i>
                    </div>

                    <div class="supplier-info">
                        <h5 class="supplier-name">
                            {{ supplier.name }}
                        </h5>

                        <div class="supplier-meta">
                            <span class="supplier-count">
                                <i class="fa-solid fa-box"></i>
                                {{ supplier.products_count || 0 }} товаров
                            </span>
                        </div>
                    </div>
                </div>

                <div class="supplier-count-badge">
                    {{ supplier.products_count || 0 }}
                </div>
            </div>

            <!-- Информация -->
            <div
                v-if="supplier.description || supplier.address"
                class="supplier-details"
            >
                <div
                    v-if="supplier.description"
                    class="supplier-detail"
                >
                    <i class="fa-regular fa-file-lines"></i>
                    <span>{{ supplier.description }}</span>
                </div>

                <div
                    v-if="supplier.address"
                    class="supplier-detail"
                >
                    <i class="fa-solid fa-location-dot"></i>
                    <span>{{ supplier.address }}</span>
                </div>
            </div>

            <!-- Товары -->
            <div class="supplier-products">
                <div class="supplier-products__heading">
                    <span>Товары поставщика</span>
                    <span class="supplier-products__count">
                        {{ supplier.products?.length || 0 }}
                        / {{ supplier.products_count || 0 }}
                    </span>
                </div>

                <div
                    v-if="supplier.products?.length"
                    class="product-list"
                >
                    <div
                        v-for="product in supplier.products"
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
                                v-if="product.category?.name"
                                class="product-row__category"
                            >
                                {{ product.category.name }}
                            </div>
                        </div>

                        <div class="product-row__action">
                            <i class="fa-solid fa-chevron-right"></i>
                        </div>
                    </div>
                </div>

                <div
                    v-else
                    class="supplier-products__empty"
                >
                    <i class="fa-regular fa-folder-open"></i>
                    <span>У этого поставщика пока нет загруженных товаров</span>
                </div>

                <!-- Загрузить ещё -->
                <div
                    v-if="supplier.products?.length < supplier.products_count"
                    class="supplier-load-more"
                >
                    <button
                        class="btn-load-more"
                        @click="loadMore(supplier.id)"
                    >
                        <i class="fa-solid fa-plus"></i>
                        Загрузить ещё товары
                    </button>
                </div>
            </div>
        </div>

        <!-- Пустой список -->
        <div
            v-if="supplierStore.items.length === 0"
            class="suppliers-empty"
        >
            <div class="suppliers-empty__icon">
                <i class="fa-solid fa-boxes-stacked"></i>
            </div>

            <h5>Поставщиков пока нет</h5>
            <p>
                Здесь появятся поставщики и их товарные позиции.
            </p>
        </div>

        <!-- Пагинация -->
        <div
            v-if="supplierStore.items.length && supplierStore.pagination"
            class="suppliers-pagination"
        >
            <Pagination
                :pagination="supplierStore.pagination"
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
import { useSuppliersStore } from "@/stores/suppliers";
import ProductCard from "@/Components/Products/ProductCard.vue";
import Pagination from "@/Components/Pagination.vue";

export default {
    name: "Suppliers",

    components: {
        ProductCard,
        Pagination,
    },

    data() {
        return {
            supplierStore: useSuppliersStore(),
            selectedProduct: null,
            pageMap: {},
        };
    },

    mounted() {
        this.fetchSuppliers();
    },

    methods: {
        async fetchDataByUrl(url) {
            await this.supplierStore.fetchByUrl(url);
        },

        openView(product) {
            this.selectedProduct = product;

            const modalElement = document.getElementById("viewProductModal");

            bootstrap.Modal.getOrCreateInstance(modalElement).show();
        },

        async fetchSuppliers() {
            await this.supplierStore.fetchSupplierWithProducts();
        },

        async loadMore(supplierId) {
            if (!this.pageMap[supplierId]) {
                this.pageMap[supplierId] = 1;
            }

            this.pageMap[supplierId]++;

            await this.supplierStore.loadMoreSupplierProducts(
                supplierId,
                this.pageMap[supplierId]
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
.suppliers-page {
    --supplier-accent: #4f7cff;
    --supplier-accent-soft: rgba(79, 124, 255, 0.10);
    --supplier-border: var(--bs-border-color, #e5e9f0);
    --supplier-muted: var(--bs-secondary-color, #7d8798);
    color: var(--bs-body-color);
}

/* Заголовок */
.suppliers-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.suppliers-eyebrow {
    color: var(--supplier-accent);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.8px;
    margin-bottom: 5px;
}

.suppliers-title {
    font-size: 25px;
    font-weight: 750;
    letter-spacing: -0.7px;
    margin: 0;
}

.suppliers-subtitle {
    color: var(--supplier-muted);
    font-size: 13px;
    margin: 6px 0 0;
}

.suppliers-total {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 10px 15px;
    border: 1px solid var(--supplier-border);
    border-radius: 12px;
    color: var(--supplier-muted);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

/* Карточка поставщика */
.supplier-card {
    overflow: hidden;
    border: 1px solid var(--supplier-border);
    border-radius: 16px;
    background: var(--bs-body-bg, #fff);
    transition: border-color .2s ease, box-shadow .2s ease;
}

.supplier-card:hover {
    border-color: rgba(79, 124, 255, .4);
    box-shadow: 0 8px 25px rgba(20, 35, 65, .055);
}

.supplier-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 19px 21px;
}

.supplier-main {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}

.supplier-icon {
    width: 45px;
    height: 45px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: var(--supplier-accent-soft);
    color: var(--supplier-accent);
    font-size: 17px;
}

.supplier-info {
    min-width: 0;
}

.supplier-name {
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 6px;
    overflow-wrap: anywhere;
}

.supplier-meta {
    color: var(--supplier-muted);
    font-size: 11px;
}

.supplier-count {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.supplier-count-badge {
    min-width: 38px;
    height: 34px;
    padding: 0 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: var(--supplier-accent-soft);
    color: var(--supplier-accent);
    font-size: 13px;
    font-weight: 800;
}

/* Описание и адрес */
.supplier-details {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 22px;
    padding: 0 21px 17px 80px;
}

.supplier-detail {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    color: var(--supplier-muted);
    font-size: 12px;
    line-height: 1.5;
}

.supplier-detail i {
    margin-top: 2px;
    color: var(--supplier-accent);
}

/* Блок товаров */
.supplier-products {
    border-top: 1px solid var(--supplier-border);
    background: var(--bs-tertiary-bg, rgba(128, 128, 128, .035));
    padding: 15px 21px 18px;
}

.supplier-products__heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 11px;
    color: var(--bs-body-color);
    font-size: 12px;
    font-weight: 700;
}

.supplier-products__count {
    color: var(--supplier-muted);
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
    background: var(--supplier-accent-soft);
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
    color: var(--supplier-muted);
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

.product-row__category {
    display: inline-flex;
    margin-top: 5px;
    padding: 3px 8px;
    border-radius: 6px;
    background: rgba(25, 135, 84, .10);
    color: #198754;
    font-size: 10px;
    font-weight: 650;
}

.product-row__action {
    color: var(--supplier-muted);
    font-size: 11px;
    transition: color .2s ease;
}

.product-row:hover .product-row__action {
    color: var(--supplier-accent);
}

.supplier-products__empty {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 14px;
    border: 1px dashed var(--supplier-border);
    border-radius: 10px;
    color: var(--supplier-muted);
    font-size: 12px;
}

/* Загрузить ещё */
.supplier-load-more {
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
    background: var(--supplier-accent-soft);
    color: var(--supplier-accent);
    font-size: 11px;
    font-weight: 700;
    transition: all .2s ease;
}

.btn-load-more:hover {
    border-color: var(--supplier-accent);
    background: var(--supplier-accent);
    color: #fff;
}

/* Пустое состояние */
.suppliers-empty {
    padding: 55px 20px;
    border: 1px dashed var(--supplier-border);
    border-radius: 16px;
    text-align: center;
}

.suppliers-empty__icon {
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 15px;
    border-radius: 18px;
    background: var(--supplier-accent-soft);
    color: var(--supplier-accent);
    font-size: 23px;
}

.suppliers-empty h5 {
    font-size: 15px;
    font-weight: 700;
    margin-bottom: 7px;
}

.suppliers-empty p {
    color: var(--supplier-muted);
    font-size: 12px;
    margin: 0;
}

.suppliers-pagination {
    display: flex;
    justify-content: center;
    margin-top: 22px;
}

/* Модальное окно */
.product-modal {
    overflow: hidden;
    border: 1px solid var(--supplier-border);
    border-radius: 16px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
}

.product-modal__header {
    padding: 19px 22px;
    border-bottom: 1px solid var(--supplier-border);
}

.product-modal__eyebrow {
    margin-bottom: 4px;
    color: var(--supplier-accent);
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
    .suppliers-heading {
        align-items: flex-start;
    }

    .suppliers-title {
        font-size: 21px;
    }

    .suppliers-total {
        padding: 8px 10px;
        font-size: 10px;
    }

    .supplier-card__header {
        padding: 15px;
    }

    .supplier-details {
        padding: 0 15px 15px;
        flex-direction: column;
        gap: 8px;
    }

    .supplier-products {
        padding: 13px 15px 15px;
    }

    .supplier-icon {
        width: 39px;
        height: 39px;
    }

    .supplier-name {
        font-size: 14px;
    }

    .product-modal__body {
        padding: 14px;
    }
}
</style>
```
