import { defineStore } from 'pinia'
import { makeAxiosFactory } from './utillites/makeAxiosFactory'
import { useAlertStore } from './utillites/useAlertStore'

export type CalendarNotePriority = 'normal' | 'important' | 'urgent'

export interface PersonalCalendarNote {
    id: number
    user_id: number
    sale_id: number | null
    note_date: string
    title: string
    body: string | null
    priority: CalendarNotePriority
    is_completed: boolean
    sale?: {
        id: number
        title: string
        status: string
        planned_delivery_date?: string | null
        agent_id?: number | null
    } | null
}

export interface PersonalCalendarNotePayload {
    note_date: string
    title: string
    body?: string | null
    priority: CalendarNotePriority
    sale_id?: number | null
}

export const usePersonalCalendarNotesStore = defineStore('personalCalendarNotes', {
    state: () => ({
        items: [] as PersonalCalendarNote[],
        loading: false,
        saving: false,
    }),
    getters: {
        byDate: (state) => (date: string) => state.items.filter(note => note.note_date === date),
    },
    actions: {
        async fetch(dateFrom: string, dateTo: string) {
            this.loading = true
            try {
                const { data } = await makeAxiosFactory('/sales/personal-notes', 'GET', {}, {
                    params: { date_from: dateFrom, date_to: dateTo }
                })
                this.items = data.notes || []
                return this.items
            } catch (error) {
                console.error('Ошибка загрузки личных заметок:', error)
                useAlertStore().show('Не удалось загрузить личные заметки', 'error')
                throw error
            } finally {
                this.loading = false
            }
        },

        async create(payload: PersonalCalendarNotePayload) {
            this.saving = true
            try {
                const { data } = await makeAxiosFactory('/sales/personal-notes', 'POST', payload)
                this.items.push(data.note)
                useAlertStore().show('Личная заметка добавлена', 'success')
                return data.note as PersonalCalendarNote
            } catch (error: any) {
                useAlertStore().show(error?.response?.data?.message || 'Не удалось создать заметку', 'error')
                throw error
            } finally {
                this.saving = false
            }
        },

        async update(id: number, payload: Partial<PersonalCalendarNotePayload>) {
            this.saving = true
            try {
                const { data } = await makeAxiosFactory(`/sales/personal-notes/${id}`, 'PUT', payload)
                const index = this.items.findIndex(note => note.id === id)
                if (index !== -1) this.items.splice(index, 1, data.note)
                useAlertStore().show('Заметка обновлена', 'success')
                return data.note as PersonalCalendarNote
            } catch (error: any) {
                useAlertStore().show(error?.response?.data?.message || 'Не удалось обновить заметку', 'error')
                throw error
            } finally {
                this.saving = false
            }
        },

        async setCompleted(note: PersonalCalendarNote, isCompleted: boolean) {
            const previous = note.is_completed
            note.is_completed = isCompleted
            try {
                const { data } = await makeAxiosFactory(
                    `/sales/personal-notes/${note.id}/complete`,
                    'PATCH',
                    { is_completed: isCompleted }
                )
                const index = this.items.findIndex(item => item.id === note.id)
                if (index !== -1) this.items.splice(index, 1, data.note)
            } catch (error: any) {
                note.is_completed = previous
                useAlertStore().show(error?.response?.data?.message || 'Не удалось изменить статус заметки', 'error')
                throw error
            }
        },

        async remove(id: number) {
            try {
                await makeAxiosFactory(`/sales/personal-notes/${id}`, 'DELETE')
                this.items = this.items.filter(note => note.id !== id)
                useAlertStore().show('Заметка удалена', 'success')
            } catch (error: any) {
                useAlertStore().show(error?.response?.data?.message || 'Не удалось удалить заметку', 'error')
                throw error
            }
        },
    }
})
