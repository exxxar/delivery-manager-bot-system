import { defineStore } from 'pinia'
import { makeAxiosFactory } from './utillites/makeAxiosFactory'

export interface Report {
    id: number
    user_id: number
    title: string
    file_name: string
    file_path: string
    report_type: string | null
    start_date: string | null
    end_date: string | null
    file_size: number
    created_at: string
    updated_at: string
}

interface ReportsPagination {
    current_page?: number
    last_page?: number
    per_page?: number
    total?: number
    from?: number | null
    to?: number | null
    first_page_url?: string | null
    last_page_url?: string | null
    next_page_url?: string | null
    prev_page_url?: string | null
    data: Report[]
    [key: string]: any
}

const path = '/reports'

function getErrorMessage(error: any, fallback: string): string {
    const responseMessage = error?.response?.data?.message
    const validationErrors = error?.response?.data?.errors

    if (responseMessage) return responseMessage

    if (validationErrors && typeof validationErrors === 'object') {
        const firstError = Object.values(validationErrors).flat()?.[0]
        if (firstError) return String(firstError)
    }

    if (error?.code === 'ECONNABORTED') {
        return 'Превышено время ожидания ответа сервера. Попробуйте ещё раз.'
    }

    if (!error?.response) {
        return 'Не удалось связаться с сервером. Проверьте подключение и повторите попытку.'
    }

    return error?.message || fallback
}

export const useReportsStore = defineStore('reports-list', {
    state: () => ({
        items: [] as Report[],
        pagination: null as ReportsPagination | null,
        loading: false,
        error: null as string | null,
        // Номер последнего запроса защищает список от перезаписи устаревшим ответом.
        requestSequence: 0,
    }),

    actions: {
        async load(url: string) {
            const requestId = ++this.requestSequence
            this.loading = true
            this.error = null

            try {
                const response = await makeAxiosFactory(url, 'GET')
                const payload = response?.data

                // Laravel paginate() возвращает объект с массивом data.
                if (!payload || !Array.isArray(payload.data)) {
                    throw new Error('Сервер вернул неожиданный формат списка отчётов.')
                }

                // Применяем ответ только если он всё ещё относится к последнему запросу.
                if (requestId === this.requestSequence) {
                    this.items = payload.data
                    this.pagination = payload as ReportsPagination
                }

                return true
            } catch (error: any) {
                if (requestId === this.requestSequence) {
                    this.error = getErrorMessage(error, 'Не удалось загрузить отчёты')
                }
                return false
            } finally {
                if (requestId === this.requestSequence) {
                    this.loading = false
                }
            }
        },

        async fetchAll(page = 1) {
            return this.load(`${path}?page=${Math.max(1, Number(page) || 1)}`)
        },

        async fetchByUrl(url: string) {
            if (!url) return this.fetchAll(1)
            return this.load(url)
        },

        async sendToTelegram(reportId: number) {
            try {
                await makeAxiosFactory(`${path}/${reportId}/send-to-telegram`, 'GET', null)
                return true
            } catch (error: any) {
                this.error = getErrorMessage(error, 'Не удалось отправить отчёт в Telegram')
                throw error
            }
        },

        async download(reportId: number) {
            try {
                const response = await makeAxiosFactory(
                    `${path}/${reportId}/download`,
                    'GET',
                    null,
                    { responseType: 'blob' }
                )

                const blob = response?.data instanceof Blob
                    ? response.data
                    : new Blob([response?.data])

                if (!blob.size) {
                    throw new Error('Сервер вернул пустой файл.')
                }

                const report = this.items.find(item => item.id === reportId)
                const fileName = report?.file_name || 'report.xlsx'
                const objectUrl = window.URL.createObjectURL(blob)
                const link = document.createElement('a')

                link.href = objectUrl
                link.download = fileName
                link.style.display = 'none'
                document.body.appendChild(link)
                link.click()
                link.remove()

                // Не отзываем object URL синхронно: браузер может не успеть начать скачивание.
                window.setTimeout(() => window.URL.revokeObjectURL(objectUrl), 1000)

                return true
            } catch (error: any) {
                this.error = getErrorMessage(error, 'Не удалось скачать отчёт')
                throw error
            }
        },

        async remove(id: number) {
            try {
                await makeAxiosFactory(`${path}/${id}`, 'DELETE')
                this.items = this.items.filter(report => report.id !== id)

                if (this.pagination) {
                    this.pagination.total = Math.max(0, (this.pagination.total || 1) - 1)
                    this.pagination.to = this.items.length
                        ? ((this.pagination.current_page || 1) - 1) * (this.pagination.per_page || 20) + this.items.length
                        : null
                    this.pagination.from = this.items.length ? ((this.pagination.current_page || 1) - 1) * (this.pagination.per_page || 20) + 1 : null
                }

                return true
            } catch (error: any) {
                this.error = getErrorMessage(error, 'Не удалось удалить отчёт')
                throw error
            }
        },

        formatFileSize(bytes: number): string {
            const value = Number(bytes)
            if (!Number.isFinite(value) || value <= 0) return '0 Б'
            const sizes = ['Б', 'КБ', 'МБ', 'ГБ', 'ТБ']
            const index = Math.min(Math.floor(Math.log(value) / Math.log(1024)), sizes.length - 1)
            return `${Math.round((value / Math.pow(1024, index)) * 100) / 100} ${sizes[index]}`
        },

        formatDate(dateString: string): string {
            if (!dateString) return '-'
            const date = new Date(dateString)
            if (Number.isNaN(date.getTime())) return '-'
            return date.toLocaleString('ru-RU', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            })
        },

        getReportTypeLabel(type: string | null): string {
            const types: Record<string, string> = {
                sales_period: 'Продажи за период',
                sales_year: 'Продажи за год',
                salary_period: 'Зарплаты за период',
                salary_report: 'Отчёт по зарплатам',
                suppliers_period: 'Поставщики за период',
                suppliers_year: 'Поставщики за год',
                suppliers_report: 'Отчёт по поставщикам',
                full_salary_report: 'Полный отчёт по зарплатам',
                full_suppliers_report: 'Полный отчёт по поставщикам',
                individual_sales: 'Индивидуальные продажи',
                sales_history: 'История продаж',
                suppliers_list: 'Список поставщиков',
                customers_list: 'Список клиентов',
                categories_list: 'Список категорий',
                products_summary: 'Сводная таблица продуктов',
                products_by_category: 'Продукты по категориям',
                products_by_supplier: 'Продукты по поставщикам',
                users_list: 'Список пользователей',
                admins_list: 'Список администраторов',
                agents_list: 'Список агентов',
                birthdays: 'Дни рождения',
            }

            return type ? (types[type] || type) : 'Отчёт'
        }
    }
})
