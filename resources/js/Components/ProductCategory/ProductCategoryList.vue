```vue
<template>
    <div class="category-list-page">

        <!-- Заголовок и панель действий -->
        <div class="category-list-heading">
            <div>
                <div class="category-list-eyebrow">УПРАВЛЕНИЕ КАТАЛОГОМ</div>
                <h3 class="category-list-title">
                    {{ forSelect ? 'Выбор категории' : 'Категории товаров' }}
                </h3>
                <p class="category-list-subtitle">
                    {{ forSelect
                    ? 'Выберите категорию для продолжения'
                    : 'Создание, редактирование и управление категориями'
                    }}
                </p>
            </div>

            <div class="category-list-total" v-if="productCategoryStore.items.length">
                <i class="fa-solid fa-layer-group"></i>
                {{ productCategoryStore.items.length }} категорий
            </div>
        </div>

        <!-- Панель выделения -->
        <div
            v-if="!forSelect && productCategoryStore.items.length"
            class="category-toolbar"
        >
            <div class="category-toolbar__left">
                <button
                    type="button"
                    class="category-toolbar__button"
                    @click="selectAll"
                >
                    <i :class="selection.length === productCategoryStore.items.length
                        ? 'fa-solid fa-square-minus'
                        : 'fa-solid fa-square-check'"
                    ></i>

                    {{ selection.length === productCategoryStore.items.length
                    ? 'Снять выделение'
                    : 'Выделить все'
                    }}
                </button>

                <span class="category-toolbar__divider"></span>

                <span class="category-toolbar__selected">
                    Выбрано: <strong>{{ selection.length }}</strong>
                </span>
            </div>

            <button
                v-if="selection.length > 0"
                type="button"
                class="category-toolbar__delete"
                @click="removeAll"
            >
                <i class="fa-regular fa-trash-can"></i>
                Удалить выделенное
            </button>
        </div>

        <!-- Карточки категорий -->
        <div
            v-for="category in productCategoryStore.items"
            :key="category.id"
            class="category-item"
            :class="{
                'category-item--selected': selection.includes(category.id),
                'category-item--select-mode': forSelect
            }"
        >
            <div
                class="category-item__main"
                @click="toggleSelection(category)"
            >
                <!-- Чекбокс -->
                <div
                    v-if="!forSelect"
                    class="category-item__checkbox"
                    :class="{ 'is-checked': selection.includes(category.id) }"
                >
                    <i
                        v-if="selection.includes(category.id)"
                        class="fa-solid fa-check"
                    ></i>
                </div>

                <!-- Иконка -->
                <div class="category-item__icon">
                    <i class="fa-solid fa-folder-open"></i>
                </div>

                <!-- Информация -->
                <div class="category-item__content">
                    <div class="category-item__title-row">
                        <h5 class="category-item__name">
                            {{ category.name }}
                        </h5>

                        <span
                            v-if="category.products_count !== undefined"
                            class="category-item__products"
                        >
                            <i class="fa-solid fa-box"></i>
                            {{ category.products_count || 0 }} товаров
                        </span>
                    </div>

                    <p
                        v-if="category.description"
                        class="category-item__description"
                    >
                        {{ category.description }}
                    </p>

                    <div class="category-item__footer">
                        <span class="category-item__id">
                            ID: {{ category.id }}
                        </span>

                        <span
                            v-if="selection.includes(category.id) && !forSelect"
                            class="category-item__selected-label"
                        >
                            <i class="fa-solid fa-check-circle"></i>
                            Выбрано
                        </span>
                    </div>
                </div>
            </div>

            <!-- Меню действий -->
            <div class="dropdown category-item__menu">
                <button
                    class="category-menu-button"
                    type="button"
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                    aria-label="Действия с категорией"
                >
                    <i class="fa-solid fa-ellipsis-vertical"></i>
                </button>

                <ul class="dropdown-menu dropdown-menu-end category-dropdown">
                    <template v-if="forSelect">
                        <li>
                            <a
                                class="dropdown-item"
                                href="#"
                                @click.prevent="$emit('select', category)"
                            >
                                <i class="fa-solid fa-check"></i>
                                Выбрать категорию
                            </a>
                        </li>
                    </template>

                    <template v-else>
                        <li>
                            <a
                                class="dropdown-item"
                                href="#"
                                @click.prevent="openViewModal(category)"
                            >
                                <i class="fa-regular fa-eye"></i>
                                Просмотреть
                            </a>
                        </li>

                        <li>
                            <a
                                class="dropdown-item"
                                href="#"
                                @click.prevent="openEditModal(category)"
                            >
                                <i class="fa-regular fa-pen-to-square"></i>
                                Редактировать
                            </a>
                        </li>

                        <li v-if="(user?.role || 0) >= 3">
                            <hr class="dropdown-divider">
                        </li>

                        <li v-if="(user?.role || 0) >= 3">
                            <a
                                class="dropdown-item category-dropdown__danger"
                                href="#"
                                @click.prevent="openDeleteModal(category)"
                            >
                                <i class="fa-regular fa-trash-can"></i>
                                Удалить
                            </a>
                        </li>
                    </template>
                </ul>
            </div>

            <!-- Режим выбора -->
            <div
                v-if="forSelect"
                class="category-item__select-indicator"
            >
                <i class="fa-solid fa-arrow-right"></i>
            </div>
        </div>

        <!-- Пустое состояние -->
        <div
            v-if="productCategoryStore.items.length === 0"
            class="category-list-empty"
        >
            <div class="category-list-empty__icon">
                <i class="fa-solid fa-layer-group"></i>
            </div>

            <h5>Категорий пока нет</h5>
            <p>
                Созданные категории появятся здесь.
            </p>
        </div>

        <!-- Пагинация -->
        <div
            v-if="productCategoryStore.items.length && productCategoryStore.pagination"
            class="category-list-pagination"
        >
            <Pagination
                :pagination="productCategoryStore.pagination"
                @page-changed="fetchDataByUrl"
            />
        </div>

        <!-- Модалка просмотра -->
        <div
            class="modal fade"
            id="viewCategoryModal"
            tabindex="-1"
            aria-hidden="true"
        >
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content category-modal">
                    <div class="modal-header category-modal__header">
                        <div>
                            <div class="category-modal__eyebrow">
                                ИНФОРМАЦИЯ
                            </div>
                            <h5 class="modal-title">Просмотр категории</h5>
                        </div>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Закрыть"
                        ></button>
                    </div>

                    <div class="modal-body category-modal__body">
                        <div v-if="selectedCategory">
                            <div class="category-view-icon">
                                <i class="fa-solid fa-folder-open"></i>
                            </div>

                            <div class="category-view-field">
                                <span>Название категории</span>
                                <strong>{{ selectedCategory.name }}</strong>
                            </div>

                            <div class="category-view-field">
                                <span>Описание</span>
                                <strong>
                                    {{ selectedCategory.description || 'Не указано' }}
                                </strong>
                            </div>

                            <div class="category-view-field">
                                <span>Идентификатор</span>
                                <strong>#{{ selectedCategory.id }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Модалка редактирования -->
        <div
            class="modal fade"
            id="editCategoryModal"
            tabindex="-1"
            aria-hidden="true"
        >
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content category-modal">
                    <div class="modal-header category-modal__header">
                        <div>
                            <div class="category-modal__eyebrow">
                                ИЗМЕНЕНИЕ ДАННЫХ
                            </div>
                            <h5 class="modal-title">Редактирование категории</h5>
                        </div>

                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Закрыть"
                        ></button>
                    </div>

                    <div class="modal-body category-modal__body">
                        <ProductCategoryForm
                            v-if="selectedCategory"
                            :initial-data="selectedCategory"
                            @saved="fetchData"
                        />
                    </div>
                </div>
            </div>
        </div>

    </div>
</template>

<script>
import Pagination from "@/Components/Pagination.vue";
import ProductCategoryForm from "@/Components/ProductCategory/ProductCategoryForm.vue";

import { useProductCategoriesStore } from "@/stores/product-categories";
import { useModalStore } from "@/stores/utillites/useConfitmModalStore";
import { useUsersStore } from "@/stores/users";

export default {
    name: "ProductCategoryList",

    components: {
        Pagination,
        ProductCategoryForm,
    },

    props: ["forSelect"],

    emits: ["select"],

    data() {
        return {
            userStore: useUsersStore(),
            modalStore: useModalStore(),
            productCategoryStore: useProductCategoriesStore(),
            selectedCategory: null,
            selection: [],
        };
    },

    created() {
        this.fetchData();
    },

    computed: {
        user() {
            return this.userStore.self || null;
        },
    },

    methods: {
        removeAll() {
            if (!this.selection.length) return;

            this.modalStore.open(
                "Вы уверены, что хотите удалить все выбранные категории?",
                () => {
                    this.productCategoryStore.removeAll([...this.selection]);
                    this.selection = [];
                },
                () => {
                    this.modalStore.close();
                    this.selection = [];
                }
            );
        },

        toggleSelection(category) {
            if (this.forSelect) {
                this.$emit("select", category);
                return;
            }

            const index = this.selection.findIndex(
                id => id === category.id
            );

            if (index === -1) {
                this.selection.push(category.id);
            } else {
                this.selection.splice(index, 1);
            }
        },

        selectAll() {
            const allSelected =
                this.selection.length === this.productCategoryStore.items.length;

            this.selection = allSelected
                ? []
                : this.productCategoryStore.items.map(item => item.id);
        },

        async fetchData(page = 1) {
            const editModalElement = document.getElementById("editCategoryModal");
            const editModal = bootstrap.Modal.getInstance(editModalElement);

            if (editModal) {
                editModal.hide();
            }

            await this.productCategoryStore.fetchAllByPage(page);
        },

        async fetchDataByUrl(url) {
            await this.productCategoryStore.fetchByUrl(url);
            this.selection = [];
        },

        openViewModal(category) {
            this.selectedCategory = category;

            const modalElement = document.getElementById("viewCategoryModal");

            bootstrap.Modal.getOrCreateInstance(modalElement).show();
        },

        openEditModal(category) {
            this.selectedCategory = null;

            this.$nextTick(() => {
                this.selectedCategory = category;

                const modalElement = document.getElementById("editCategoryModal");

                bootstrap.Modal.getOrCreateInstance(modalElement).show();
            });
        },

        openDeleteModal(category) {
            this.selectedCategory = category;

            this.modalStore.open(
                `Вы уверены, что хотите удалить категорию "${category.name}"?`,
                () => {
                    this.productCategoryStore.remove(this.selectedCategory.id);
                    this.selection = [];
                    this.productCategoryStore.fetchAllByPage();
                },
                () => {
                    this.modalStore.close();
                    this.selection = [];
                }
            );
        },
    },
};
</script>

<style scoped>
.category-list-page {
    --category-accent: #4f7cff;
    --category-accent-soft: rgba(79, 124, 255, .10);
    --category-border: var(--bs-border-color, #e5e9f0);
    --category-muted: var(--bs-secondary-color, #7d8798);

    color: var(--bs-body-color);
}

/* Заголовок */
.category-list-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 23px;
}

.category-list-eyebrow {
    margin-bottom: 5px;
    color: var(--category-accent);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.8px;
}

.category-list-title {
    margin: 0;
    font-size: 25px;
    font-weight: 750;
    letter-spacing: -.7px;
}

.category-list-subtitle {
    margin: 6px 0 0;
    color: var(--category-muted);
    font-size: 13px;
}

.category-list-total {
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

/* Панель управления */
.category-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 13px;
    padding: 12px 15px;
    border: 1px solid var(--category-border);
    border-radius: 12px;
    background: var(--bs-tertiary-bg, rgba(128, 128, 128, .035));
}

.category-toolbar__left {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 13px;
}

.category-toolbar__button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--category-accent);
    font-size: 12px;
    font-weight: 700;
}

.category-toolbar__button:hover {
    opacity: .75;
}

.category-toolbar__divider {
    width: 1px;
    height: 17px;
    background: var(--category-border);
}

.category-toolbar__selected {
    color: var(--category-muted);
    font-size: 11px;
}

.category-toolbar__selected strong {
    color: var(--bs-body-color);
}

.category-toolbar__delete {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 12px;
    border: 1px solid rgba(220, 53, 69, .25);
    border-radius: 8px;
    background: rgba(220, 53, 69, .08);
    color: #dc3545;
    font-size: 11px;
    font-weight: 700;
    transition: all .2s ease;
}

.category-toolbar__delete:hover {
    border-color: #dc3545;
    background: #dc3545;
    color: #fff;
}

/* Карточка */
.category-item {
    position: relative;
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 9px;
    padding: 15px 16px;
    border: 1px solid var(--category-border);
    border-radius: 13px;
    background: var(--bs-body-bg, #fff);
    transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
}

.category-item:hover {
    border-color: rgba(79, 124, 255, .4);
    box-shadow: 0 5px 18px rgba(20, 35, 65, .045);
}

.category-item--selected {
    border-color: var(--category-accent);
    background: var(--category-accent-soft);
    box-shadow: 0 0 0 1px rgba(79, 124, 255, .08);
}

.category-item__main {
    display: flex;
    align-items: center;
    flex: 1;
    gap: 13px;
    min-width: 0;
    cursor: pointer;
}

.category-item__checkbox {
    width: 19px;
    height: 19px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1.5px solid var(--category-border);
    border-radius: 5px;
    color: #fff;
    font-size: 10px;
    transition: all .2s ease;
}

.category-item__checkbox.is-checked {
    border-color: var(--category-accent);
    background: var(--category-accent);
}

.category-item__icon {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: var(--category-accent-soft);
    color: var(--category-accent);
    font-size: 17px;
}

.category-item__content {
    flex: 1;
    min-width: 0;
}

.category-item__title-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px 12px;
}

.category-item__name {
    margin: 0;
    color: var(--bs-body-color);
    font-size: 14px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.category-item__products {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 8px;
    border-radius: 6px;
    background: rgba(25, 135, 84, .10);
    color: #198754;
    font-size: 10px;
    font-weight: 700;
}

.category-item__description {
    margin: 5px 0 0;
    color: var(--category-muted);
    font-size: 11px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.category-item__footer {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 7px;
}

.category-item__id {
    color: var(--category-muted);
    font-size: 10px;
}

.category-item__selected-label {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: var(--category-accent);
    font-size: 10px;
    font-weight: 700;
}

/* Меню */
.category-item__menu {
    flex-shrink: 0;
}

.category-menu-button {
    width: 34px;
    height: 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid transparent;
    border-radius: 9px;
    background: transparent;
    color: var(--category-muted);
    transition: all .2s ease;
}

.category-menu-button:hover,
.category-menu-button[aria-expanded="true"] {
    border-color: var(--category-border);
    background: var(--bs-tertiary-bg);
    color: var(--category-accent);
}

.category-dropdown {
    min-width: 190px;
    padding: 6px;
    border: 1px solid var(--category-border);
    border-radius: 11px;
    background: var(--bs-body-bg);
    box-shadow: 0 10px 30px rgba(0, 0, 0, .12);
}

.category-dropdown .dropdown-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 10px;
    border-radius: 7px;
    color: var(--bs-body-color);
    font-size: 12px;
}

.category-dropdown .dropdown-item i {
    width: 15px;
    color: var(--category-muted);
    text-align: center;
}

.category-dropdown .dropdown-item:hover {
    background: var(--category-accent-soft);
    color: var(--category-accent);
}

.category-dropdown .category-dropdown__danger,
.category-dropdown .category-dropdown__danger i {
    color: #dc3545;
}

.category-dropdown .category-dropdown__danger:hover {
    background: rgba(220, 53, 69, .09);
}

/* Режим выбора */
.category-item--select-mode {
    cursor: pointer;
}

.category-item--select-mode .category-item__main {
    cursor: pointer;
}

.category-item__select-indicator {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: var(--category-accent-soft);
    color: var(--category-accent);
    font-size: 12px;
}

/* Пустое состояние */
.category-list-empty {
    padding: 55px 20px;
    border: 1px dashed var(--category-border);
    border-radius: 16px;
    text-align: center;
}

.category-list-empty__icon {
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

.category-list-empty h5 {
    margin-bottom: 7px;
    font-size: 15px;
    font-weight: 700;
}

.category-list-empty p {
    margin: 0;
    color: var(--category-muted);
    font-size: 12px;
}

/* Пагинация */
.category-list-pagination {
    display: flex;
    justify-content: center;
    margin-top: 22px;
}

/* Модальные окна */
.category-modal {
    overflow: hidden;
    border: 1px solid var(--category-border);
    border-radius: 16px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
}

.category-modal__header {
    padding: 19px 22px;
    border-bottom: 1px solid var(--category-border);
}

.category-modal__eyebrow {
    margin-bottom: 4px;
    color: var(--category-accent);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.category-modal .modal-title {
    font-size: 17px;
    font-weight: 750;
}

.category-modal__body {
    padding: 22px;
}

.category-view-icon {
    width: 55px;
    height: 55px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 20px;
    border-radius: 15px;
    background: var(--category-accent-soft);
    color: var(--category-accent);
    font-size: 22px;
}

.category-view-field {
    display: flex;
    flex-direction: column;
    gap: 5px;
    padding: 12px 0;
    border-bottom: 1px solid var(--category-border);
}

.category-view-field:last-child {
    border-bottom: 0;
}

.category-view-field span {
    color: var(--category-muted);
    font-size: 10px;
    font-weight: 600;
}

.category-view-field strong {
    color: var(--bs-body-color);
    font-size: 13px;
    font-weight: 650;
    overflow-wrap: anywhere;
}

/* Мобильная версия */
@media (max-width: 576px) {
    .category-list-heading {
        align-items: flex-start;
        gap: 10px;
    }

    .category-list-title {
        font-size: 21px;
    }

    .category-list-total {
        padding: 8px 10px;
        font-size: 10px;
    }

    .category-item {
        padding: 12px;
        gap: 7px;
    }

    .category-item__main {
        gap: 9px;
    }

    .category-item__icon {
        width: 37px;
        height: 37px;
        font-size: 15px;
    }

    .category-item__name {
        font-size: 12px;
    }

    .category-toolbar {
        padding: 10px;
    }

    .category-toolbar__left {
        gap: 9px;
    }

    .category-modal__body {
        padding: 15px;
    }
}
</style>
```
