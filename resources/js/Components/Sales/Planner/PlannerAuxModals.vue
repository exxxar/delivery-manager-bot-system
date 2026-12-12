<template>
<div class="dp-aux-modals">
        <!-- КАРТОЧКА СДЕЛКИ, ОТКРЫТАЯ ИЗ НАПОМИНАНИЯ -->
        <div v-if="saleCardModalOpen && focusedSale" class="dp-overlay dp-overlay--top"
             @click.self="closeSaleCardModal">
            <section class="dp-modal dp-modal--sale-card" role="dialog" aria-modal="true"
                     :aria-label="`Сделка #${focusedSale.id}`">
                <header class="dp-modal__header">
                    <div>
                        <span class="dp-eyebrow">Карточка сделки</span>
                        <h2>{{ focusedSale.title || `Сделка #${focusedSale.id}` }}</h2>
                    </div>
                    <button type="button" class="dp-close" aria-label="Закрыть карточку" @click="closeSaleCardModal"><i
                        class="fa-solid fa-xmark"></i></button>
                </header>
                <div class="dp-modal__body">
                    <SaleCard
                        :sale="focusedSale"
                        :field_visible="{}"
                        :saleStatuses="saleStatuses"
                        @toggle-selection="selectedSaleId = $event"
                        @open-comments="vm.$emit('open-sale-comments', $event)"
                    >
                        <template #actions>
                            <button type="button" class="sale-card__menu-button" title="Редактировать"
                                    @click.stop="editSale(focusedSale)"><i class="fa-solid fa-pen"></i></button>
                            <button type="button" class="sale-card__menu-button dp-delete-card-button"
                                    title="Удалить сделку" @click.stop="requestSaleDelete(focusedSale)">
                                <i class="fa-regular fa-trash-can"></i>
                            </button>
                        </template>
                    </SaleCard>
                </div>
            </section>
        </div>

        <!-- ПОДТВЕРЖДЕНИЕ УДАЛЕНИЯ СДЕЛКИ -->
        <div v-if="saleToDelete" class="dp-overlay dp-overlay--top" @click.self="cancelSaleDelete">
            <section class="dp-modal dp-modal--confirm" role="alertdialog" aria-modal="true"
                     aria-labelledby="dp-delete-title">
                <header class="dp-modal__header">
                    <div>
                        <span class="dp-eyebrow">Подтверждение действия</span>
                        <h2 id="dp-delete-title">Удалить сделку?</h2>
                    </div>
                    <button type="button" class="dp-close" aria-label="Закрыть"
                            :disabled="deletingSale" @click="cancelSaleDelete">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="dp-modal__body">
                    <div class="dp-delete-warning">
                        <span class="dp-delete-warning__icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
                        <div>
                            <strong>{{ saleToDelete.title || `Сделка #${saleToDelete.id}` }}</strong>
                            <p>Сделка будет удалена. Это действие нельзя отменить.</p>
                        </div>
                    </div>
                    <footer class="dp-modal__footer">
                        <button type="button" class="dp-btn dp-btn--light"
                                :disabled="deletingSale" @click="cancelSaleDelete">Отмена
                        </button>
                        <button type="button" class="dp-btn dp-btn--danger"
                                :disabled="deletingSale" @click="confirmSaleDelete">
                            <i :class="deletingSale ? 'fa-solid fa-spinner fa-spin' : 'fa-regular fa-trash-can'"></i>
                            {{ deletingSale ? 'Удаляем…' : 'Удалить сделку' }}
                        </button>
                    </footer>
                </div>
            </section>
        </div>

        <!-- СОЗДАНИЕ / РЕДАКТИРОВАНИЕ ЛИЧНОЙ ЗАМЕТКИ -->
        <div v-if="noteModalOpen" class="dp-overlay dp-overlay--top" @click.self="noteModalOpen = false">
            <section class="dp-modal dp-modal--note" role="dialog" aria-modal="true" aria-label="Личная заметка">
                <header class="dp-modal__header">
                    <div><span class="dp-eyebrow">Только для вас</span>
                        <h2>{{ noteForm.id ? 'Изменить заметку' : 'Новая заметка' }}</h2></div>
                    <button type="button" class="dp-close" @click="noteModalOpen = false"><i
                        class="fa-solid fa-xmark"></i></button>
                </header>
                <form class="dp-modal__body" @submit.prevent="saveNote">
                    <label class="dp-field"><span>Дата</span><input v-model="noteForm.note_date" type="date"
                                                                    class="form-control" required></label>
                    <label class="dp-field"><span>Заголовок</span><input v-model.trim="noteForm.title" type="text"
                                                                         class="form-control" maxlength="180"
                                                                         placeholder="Например, позвонить клиенту"
                                                                         required></label>
                    <label class="dp-field"><span>Описание</span><textarea v-model="noteForm.body" class="form-control"
                                                                           rows="3"
                                                                           placeholder="Подробности, телефон, что не забыть…"></textarea></label>
                    <label class="dp-field"><span>Приоритет</span><select v-model="noteForm.priority"
                                                                          class="form-select">
                        <option value="normal">Обычный</option>
                        <option value="important">Важный</option>
                        <option value="urgent">Срочный</option>
                    </select></label>
                    <label class="dp-field"><span>Связать со сделкой <small>(необязательно)</small></span><select
                        v-model.number="noteForm.sale_id" class="form-select">
                        <option :value="null">Без привязки</option>
                        <option v-for="sale in (selectedDate ? selectedDaySales : [])" :key="sale.id" :value="sale.id">
                            #{{ sale.id }} — {{ sale.title || 'Без названия' }}
                        </option>
                    </select></label>
                    <div class="dp-form-hint"><i class="fa-solid fa-lock"></i> Заметку видите только вы. Она не изменит
                        дату доставки сделки.
                    </div>
                    <footer class="dp-modal__footer">
                        <button type="button" class="dp-btn dp-btn--light" @click="noteModalOpen = false">Отмена
                        </button>
                        <button type="submit" class="dp-btn dp-btn--primary"
                                :disabled="notesStore.saving || !noteForm.title"><i
                            class="fa-solid fa-check"></i>{{ notesStore.saving ? 'Сохраняем…' : 'Сохранить заметку' }}
                        </button>
                    </footer>
                </form>
            </section>
        </div>

        <!-- РЕДАКТИРОВАНИЕ СДЕЛКИ ЧЕРЕЗ СУЩЕСТВУЮЩУЮ ФОРМУ -->
        <div v-if="saleFormOpen" class="dp-overlay dp-overlay--top" @click.self="saleFormOpen = false">
            <section class="dp-modal dp-modal--sale" role="dialog" aria-modal="true" aria-label="Редактирование сделки">
                <header class="dp-modal__header">
                    <div>
                        <span class="dp-eyebrow">{{
                                editingSale ? `Сделка #${editingSale.id}` : 'Новая продажа'
                            }}</span>
                        <h2>{{ editingSale ? 'Редактирование доставки' : 'Создание продажи' }}</h2>
                    </div>
                    <button type="button" class="dp-close" @click="saleFormOpen = false"><i
                        class="fa-solid fa-xmark"></i></button>
                </header>
                <div class="dp-modal__body">
                    <SaleForm
                        v-if="saleFormOpen"
                        :initialData="editingSale"
                        :prefillData="saleFormPrefill"
                        @saved="onSaleSaved"
                    />
                </div>
            </section>
        </div>

</div>
</template>

<script>
import plannerVmMixin from './plannerVmMixin'
import SaleCard from '../Forms/SaleCard.vue'
import SaleForm from '../SaleForm.vue'
export default {
    name: 'PlannerAuxModals',
    mixins: [plannerVmMixin],
    components: {SaleCard, SaleForm},
}
</script>
