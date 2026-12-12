import {defineStore} from 'pinia'
import {makeAxiosFactory} from './utillites/makeAxiosFactory'
import axios, {AxiosError} from "axios";
import {useAlertStore} from "./utillites/useAlertStore";

export interface Sale {
    id: number
    title: string
    description?: string
    status: 'pending' | 'planned' | 'assigned' | 'delivered' | 'completed' | 'rejected'
    planned_delivery_date?: string
    actual_delivery_date?: string
    due_date?: string
    sale_date?: string
    quantity?: number
    total_price?: number
    payment_type?: number
    payment_document_name?: string
    agent_id?: number
    customer_id?: number
    supplier_id?: number
    product_id?: number

}

const path: string = '/sales'


export const useSalesStore = defineStore('sales', {
    state: () => ({
        items: [] as Sale[],
        bad_items: [] as Sale[],
        not_verified_items: [] as Sale[],
        loading: false,
        filters: null,
        progress: 0,
        error: null as string | null,

        // Планировщик: сводка месяца и отдельные кэши страниц.
        planningItems: [] as Sale[],
        planningLoading: false,
        planningData: null as any,
        planningSummary: null as any,
        planningSummaryRequestId: 0,
        planningDayCache: {} as Record<string, any>,
        planningDayLoading: {} as Record<string, boolean>,
        planningAgentCache: {} as Record<string, any>,
        planningAgentLoading: {} as Record<string, boolean>,

        incompleteItems: [],
        incompletePagination: null,
        incompleteLoading: false,

        myDeliveries: [],
        myDeliveriesPagination: null,
        myDeliveriesStats: null,
        myDeliveriesLoading: false,

        sort: {field: 'id', direction: 'desc'} as { field: string; direction: 'asc' | 'desc' }
    }),
    getters: {
        byId: (s) => (id: number) => s.items.find(x => x.id === id),
    },
    actions: {

        /**
         * Загружает только месячную сводку: количество сделок по датам
         * и агрегаты по администраторам. Полные модели сделок не запрашиваются.
         */
        async fetchPlanning(
            dateFrom: string,
            dateTo: string,
            mode: 'planned' | 'actual' = 'planned',
            includeUnfinished = false
        ) {
            const requestId = ++this.planningSummaryRequestId
            this.planningLoading = true

            try {
                const { data } = await makeAxiosFactory(
                    '/sales/planning',
                    'GET',
                    {},
                    {
                        params: {
                            date_from: dateFrom,
                            date_to: dateTo,
                            mode,
                            view: 'summary',
                            include_unfinished: includeUnfinished ? 1 : 0
                        }
                    }
                )

                // Не позволяем ответу предыдущего месяца затереть новый.
                if (requestId === this.planningSummaryRequestId) {
                    this.planningSummary = data
                    this.planningData = data
                    this.planningItems = []
                }

                return data
            } catch (error) {
                console.error('Ошибка загрузки сводки планировщика:', error)
                if (requestId === this.planningSummaryRequestId) {
                    useAlertStore().show('Не удалось загрузить сводку доставок', 'error')
                }
                throw error
            } finally {
                if (requestId === this.planningSummaryRequestId) {
                    this.planningLoading = false
                }
            }
        },

        /**
         * Загружает одну страницу сделок выбранного дня.
         * Ответы кэшируются по режиму, дате и странице.
         */
        async fetchPlanningDay(
            date: string,
            dateFrom: string,
            dateTo: string,
            mode: 'planned' | 'actual' = 'planned',
            page = 1,
            perPage = 25,
            force = false,
            includeUnfinished = false,
            allStatuses = false
        ) {
            const cacheKey = `${mode}:${date}:${page}:${perPage}:unfinished-${includeUnfinished ? 1 : 0}:all-${allStatuses ? 1 : 0}`

            if (!force && this.planningDayCache[cacheKey]) {
                return this.planningDayCache[cacheKey]
            }

            this.planningDayLoading[cacheKey] = true

            try {
                const { data } = await makeAxiosFactory(
                    '/sales/planning',
                    'GET',
                    {},
                    {
                        params: {
                            date_from: dateFrom,
                            date_to: dateTo,
                            date,
                            mode,
                            view: 'day',
                            page,
                            per_page: perPage,
                            include_unfinished: includeUnfinished ? 1 : 0,
                            all_statuses: allStatuses ? 1 : 0
                        }
                    }
                )

                this.planningDayCache[cacheKey] = data
                if (page === 1) {
                    this.planningItems = data.data || []
                }

                return data
            } catch (error) {
                console.error('Ошибка загрузки сделок за день:', error)
                throw error
            } finally {
                delete this.planningDayLoading[cacheKey]
            }
        },

        /**
         * Загружает постраничный список сделок выбранного администратора.
         * agentId=0 означает сделки без назначенного администратора.
         */
        async fetchPlanningAgent(
            agentId: number,
            dateFrom: string,
            dateTo: string,
            mode: 'planned' | 'actual' = 'planned',
            page = 1,
            perPage = 25,
            force = false,
            includeUnfinished = false
        ) {
            const cacheKey = `${mode}:${dateFrom}:${dateTo}:${agentId}:${page}:${perPage}:unfinished-${includeUnfinished ? 1 : 0}`

            if (!force && this.planningAgentCache[cacheKey]) {
                return this.planningAgentCache[cacheKey]
            }

            this.planningAgentLoading[cacheKey] = true

            try {
                const { data } = await makeAxiosFactory(
                    '/sales/planning',
                    'GET',
                    {},
                    {
                        params: {
                            date_from: dateFrom,
                            date_to: dateTo,
                            agent_id: agentId,
                            mode,
                            view: 'agent',
                            page,
                            per_page: perPage,
                            include_unfinished: includeUnfinished ? 1 : 0
                        }
                    }
                )

                this.planningAgentCache[cacheKey] = data
                return data
            } catch (error) {
                console.error('Ошибка загрузки сделок администратора:', error)
                throw error
            } finally {
                delete this.planningAgentLoading[cacheKey]
            }
        },

        /**
         * Отдельный endpoint календаря конкретного администратора.
         * view=summary возвращает агрегаты по датам, view=day — страницу сделок за день.
         */
        async fetchPlanningAgentCalendar(
            agentId: number,
            dateFrom: string,
            dateTo: string,
            mode: 'planned' | 'actual' = 'planned',
            view: 'summary' | 'day' = 'summary',
            date: string | null = null,
            page = 1,
            perPage = 25,
            includeUnfinished = false,
            allStatuses = false
        ) {
            const { data } = await makeAxiosFactory(
                '/sales/planning/agent-calendar',
                'GET',
                {},
                {
                    params: {
                        agent_id: agentId,
                        date_from: dateFrom,
                        date_to: dateTo,
                        mode,
                        view,
                        date: date || undefined,
                        page,
                        per_page: perPage,
                        include_unfinished: includeUnfinished ? 1 : 0,
                        all_statuses: allStatuses ? 1 : 0,
                    }
                }
            )
            return data
        },

        clearPlanningCache() {
            this.planningDayCache = {}
            this.planningAgentCache = {}
        },

        async fetchMyDeliveries(page = 1, month = null, status = 'all', perPage = 20) {
            this.myDeliveriesLoading = true
            try {
                const params = new URLSearchParams()
                params.append('page', String(page))
                params.append('per_page', String(perPage))
                params.append('status', status)

                if (month) {
                    params.append('month', month)
                }

                const { data } = await makeAxiosFactory(
                    `/supplier/my-deliveries?${params.toString()}`,
                    'GET'
                )

                this.myDeliveries = data.data
                this.myDeliveriesPagination = {
                    current_page: data.current_page,
                    last_page: data.last_page,
                    per_page: data.per_page,
                    total: data.total,
                    from: data.from,
                    to: data.to,
                    links: data.links || [],
                }
                this.myDeliveriesStats = data.stats

                return data
            } catch (e) {
                console.error('Ошибка загрузки моих доставок:', e)
                useAlertStore().show('Не удалось загрузить доставки', 'error')
            } finally {
                this.myDeliveriesLoading = false
            }
        },
        async fetchIncomplete(page = 1, perPage = 20, filters = {}) {
            this.incompleteLoading = true
            try {
                const params = new URLSearchParams()
                params.append('page', String(page))
                params.append('per_page', String(perPage))

                // 🔹 Критерии незавершённости
                if ('include_missing_date' in filters) {
                    params.append('include_missing_date', filters.include_missing_date ? '1' : '0')
                }
                if ('include_status' in filters) {
                    params.append('include_status', filters.include_status ? '1' : '0')
                }
                if ('include_missing_price' in filters) {
                    params.append('include_missing_price', filters.include_missing_price ? '1' : '0')
                }

                // 🔹 Фильтр по датам
                if (filters.date_from) {
                    params.append('date_from', filters.date_from)
                }
                if (filters.date_to) {
                    params.append('date_to', filters.date_to)
                }

                const { data } = await makeAxiosFactory('/sales/incomplete', 'GET', {}, { params })

                this.incompleteItems = data.data

                // 🔹 ИСПРАВЛЕНО: сохраняем ПОЛНУЮ структуру пагинации Laravel
                this.incompletePagination = {
                    current_page: data.current_page,
                    last_page: data.last_page,
                    per_page: data.per_page,
                    total: data.total,
                    from: data.from,
                    to: data.to,
                    // 🔹 ВАЖНО: эти поля нужны для работы компонента Pagination
                    prev_page_url: data.prev_page_url,
                    next_page_url: data.next_page_url,
                    first_page_url: data.first_page_url,
                    last_page_url: data.last_page_url,
                    links: data.links || [],
                    path: data.path,
                }
            } catch (e) {
                console.error('Ошибка загрузки незавершённых сделок:', e)
                useAlertStore().show('Не удалось загрузить незавершённые сделки', 'error')
            } finally {
                this.incompleteLoading = false
            }
        },
        async bulkDelete(ids: number[]) {
            if (!ids || ids.length === 0) {
                useAlertStore().show('Не выбрано ни одной сделки', 'warning')
                return
            }

            this.loading = true
            try {
                const { data } = await makeAxiosFactory('/sales/bulk-delete', 'POST',{ ids })

                // Удаляем из всех локальных списков
                this.items = this.items.filter((item: any) => !ids.includes(item.id))
                this.incompleteItems = this.incompleteItems.filter((item: any) => !ids.includes(item.id))
                this.bad_items = (this.bad_items || []).filter((item: any) => !ids.includes(item.id))

                // Обновляем пагинацию (примерное значение)
                if (this.incompletePagination) {
                    this.incompletePagination.total = Math.max(0, this.incompletePagination.total - ids.length)
                }

                useAlertStore().show(data.message || `Удалено сделок: ${ids.length}`, 'success')
                return data
            } catch (e: any) {
                const message = e?.response?.data?.message || 'Ошибка массового удаления'
                useAlertStore().show(message, 'error')
                throw e
            } finally {
                this.loading = false
            }
        },
        // 🔹 НОВЫЙ: загрузка данных за месяц с группировкой
        async fetchMonthData(month: string, page = 1, daysPerPage = 7) {
            this.loading = true
            this.error = null
            try {
                const params = new URLSearchParams()
                params.append('month', month)
                params.append('page', String(page))
                params.append('days_per_page', String(daysPerPage))

                // Применяем фильтры
                if (this.filters) {
                    Object.entries(this.filters).forEach(([key, value]) => {
                        if (value !== null && value !== undefined && value !== '') {
                            params.append(key, String(value))
                        }
                    })
                }

                const { data } = await makeAxiosFactory(`/sales?${params.toString()}`, 'GET')

                this.groupedMonth = data
                this.pagination = data.pagination

                // Для обратной совместимости - заполняем items всеми сделками из дней
                this.items = data.days.flatMap((day: DayGroup) => day.items)

                return data
            } catch (e: any) {
                this.error = e?.message || 'Не удалось загрузить данные'
                throw e
            } finally {
                this.loading = false
            }
        },
        async fetchNotVerified(payload = {size:50, page: 1, date_from: null, date_to: null, agent_id:null}) {
            this.loading = true
            this.error = null

            let size = payload.size || 50
            let page = payload.page || 1


            try {
                const {data} = await makeAxiosFactory(`${path}/not-verified?page=${page}&size=${size}`, 'POST',payload)

                this.not_verified_items = [...this.not_verified_items, ...data.data]
                delete data.data
                this.not_verified_pagination = data

            } catch (e: any) {
                this.error = e?.message || 'Failed to load sales'
            } finally {
                this.loading = false
            }
        },
        // @ts-ignore
        async fetchAll() {
            this.loading = true
            this.error = null
            try {
                const {data} = await makeAxiosFactory(`${path}`, 'GET')
                this.items = data
            } catch (e: any) {
                this.error = e?.message || 'Failed to load sales'
            } finally {
                this.loading = false
            }
        },
        async acceptAll(ids: number[]) {
            await makeAxiosFactory(`${path}/accept-all`, 'POST', {
                ids: ids
            })

        },
        async selfSalesFiltered(page = 1, size = 30) {
            const params = new URLSearchParams()

            // фильтры
            // @ts-ignore
            Object.entries(this.filters).forEach(([key, value]) => {
                if (value !== null && value !== undefined && value !== '') {
                    params.append(key, String(value))
                }
            })

            // сортировка
            params.append('sort_field', this.sort.field)
            params.append('sort_direction', this.sort.direction)

            // пагинация
            params.append('page', String(page))
            params.append('size', String(size))

            const {data} = await makeAxiosFactory(`${path}/self-sales?${params.toString()}`, 'GET')
            this.items = data.data
            this.pagination = data
            return true
        },
        async fetchBadData() {
            const {data} = await makeAxiosFactory(`${path}/bad-sales`, 'GET')
            this.bad_items = data
            return true
        },
        async fetchFiltered(page = 1, size = 30) {
            const params = new URLSearchParams()

            // фильтры
            // @ts-ignore
            Object.entries(this.filters).forEach(([key, value]) => {
                if (value !== null && value !== undefined && value !== '') {
                    params.append(key, String(value))
                }
            })

            // сортировка
            params.append('sort_field', this.sort.field)
            params.append('sort_direction', this.sort.direction)

            // пагинация
            params.append('page', String(page))
            params.append('size', String(size))

            const {data} = await makeAxiosFactory(`${path}?${params.toString()}`, 'GET')
            this.items = data.data
            this.pagination = data
            return true
        },

        setFilters(filters: Record<string, any>) {
            this.filters = filters
        },

        setSort(field: string, direction: 'asc' | 'desc') {
            this.sort = {field, direction}
        },
        // @ts-ignore
        async fetchAllByPage(page = 1) {
            const {data} = await makeAxiosFactory(`${path}?page=${page}`, 'GET')
            this.items = data.data
            this.pagination = data
        },
        // @ts-ignore
        async fetchByUrl(url: string) {
            const params = new URLSearchParams()

            // фильтры
            // @ts-ignore
            Object.entries(this.filters).forEach(([key, value]) => {
                if (value !== null && value !== undefined && value !== '') {
                    params.append(key, String(value))
                }
            })

            // сортировка
            params.append('sort_field', this.sort.field)
            params.append('sort_direction', this.sort.direction)

            params.delete("page")

            console.log("Test 2", url)

            const {data} = await makeAxiosFactory(`${url}&${params.toString()}`, 'GET')

            this.items = data.data
            this.pagination = data
        },
        async sendPaymentDocumentToTg(id: number) {
            try {
                const {data} = await makeAxiosFactory(`${path}/payment-document/${id}`, 'GET')
                return true
            } catch (e: any) {
                this.error = e?.message || 'Failed to load sale'
                throw e
            }
        },
        async fetchOne(id: number) {
            try {
                const {data} = await makeAxiosFactory(`${path}/${id}`, 'GET')
                return data as Sale
            } catch (e: any) {
                this.error = e?.message || 'Failed to load sale'
                throw e
            }
        },

        async approveSale(id: number) {
            try {
                const {data} = await makeAxiosFactory(`${path}/approve/${id}`, 'GET')
                return data as Sale
            } catch (e: any) {
                this.error = e?.message || 'Failed to load sale'
                throw e
            }
        },

        async declineSale(id: number) {
            try {
                const {data} = await makeAxiosFactory(`${path}/decline/${id}`, 'GET')
                return data as Sale
            } catch (e: any) {
                this.error = e?.message || 'Failed to load sale'
                throw e
            }
        },

        async create(payload: object, file: null) {
            const formData = new FormData()

            Object.keys(payload)
                .forEach(key => {
                    const item = payload[key] || ''
                    if (typeof item === 'object')
                        formData.append(key, JSON.stringify(item))
                    else
                        formData.append(key, item)
                });

            if (file)
                formData.append('file', file)

            const {data} = await makeAxiosFactory(`${path}`, 'POST', formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            })

            this.items.push(data)
            return data as Sale
        },

        async update(id: number, payload: object, file: null) {
            const formData = new FormData()
            Object.keys(payload)
                .forEach(key => {
                    const item = payload[key] || ''
                    if (typeof item === 'object')
                        formData.append(key, JSON.stringify(item))
                    else
                        formData.append(key, item)
                });

            if (file)
                formData.append('file', file)

            const {data} = await makeAxiosFactory(`${path}/${id}`, 'POST', formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            })

            const idx = this.items.findIndex(x => x.id === id)
            if (idx !== -1) this.items[idx] = data
            return data as Sale
        },


        async confirmDealAndPayment(sale: object) {
            try {
                const formData = new FormData()
                formData.append("id", sale.id || null)
                formData.append("payment_type", sale.payment_type || 0)
                formData.append("sale_date", sale.sale_date || '')
                formData.append("actual_delivery_date", sale.actual_delivery_date || '')
                formData.append("quantity", sale.quantity || 1)
                formData.append("total_price", sale.total_price)
                formData.append("receipt_is_lost", sale.receipt_is_lost || false)
                formData.append("same_sale_delivery_date", sale.same_sale_delivery_date || false)
                formData.append("additional_comment", sale.additional_comment || '')
                formData.append("need_additional_comment", sale.need_additional_comment || false)
                formData.append("status", "completed")

                this.progress = 0

                if ((sale.files || []).length > 0)
                    sale.files.forEach((file, index) => {
                        formData.append(`files[${index}]`, file)
                    })


                const {data} = await makeAxiosFactory(`${path}/confirm-deal-payment`, 'POST', formData, {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    },
                    onUploadProgress: (e) => {
                        if (e.total) {
                            this.progress =
                                Math.round((e.loaded * 100) / (e.total));
                        }
                    },
                })

                await this.fetchAllByPage(this.pagination?.current_page || 1)
                return data

            } catch (error: any) {
                throw error
            }
        },

        async confirmPayment(sale: object) {
            try {
                const formData = new FormData()
                // @ts-ignore
                formData.append("id", sale.id || null)
                // @ts-ignore
                formData.append("payment_type", sale.payment_type || 0)
                // @ts-ignore
                formData.append("receipt_is_lost", sale.receipt_is_lost || false)
                // @ts-ignore
                if (sale.file)
                    // @ts-ignore
                    formData.append('file', sale.file)

                const {data} = await makeAxiosFactory(`${path}/confirm-payment`, 'POST', formData, {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                })

                await this.fetchAllByPage(this.pagination?.current_page || 1)
                return data

            } catch (error: any) {
                throw error
            }
        },
        // 🔹 Подтверждение сделки
        async confirmDeal(sale: object) {
            try {

                // @ts-ignore
                const {data} = await makeAxiosFactory(`${path}/confirm-deal`, 'POST', {
                    ...sale,
                    status: 'completed',
                })
                // обновляем список
                await this.fetchAllByPage(this.pagination?.current_page || 1)
                return data
            } catch (error: any) {
                console.error('Ошибка подтверждения сделки:', error)
                throw error
            }
        },

        // 🔹 Удаление продажи
        async deleteSale(id: number) {
            try {
                await makeAxiosFactory(`${path}/${id}`, 'DELETE')
                this.items = this.items.filter(s => s.id !== id)
                return true
            } catch (error: any) {
                console.error('Ошибка удаления продажи:', error)
                throw error
            }
        },
        async cancelDeal(sale: any) {
            try {
                const {data} = await makeAxiosFactory(`${path}/${sale.id}`, 'PUT', {
                    ...sale,
                    status: 'rejected'
                })
                // обновляем список на текущей странице
                await this.fetchAllByPage(this.pagination?.current_page || 1)
                return data
            } catch (error: any) {
                console.error('Ошибка отмены сделки:', error)
                throw error
            }
        }

    },
})
