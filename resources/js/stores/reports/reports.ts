import { defineStore } from 'pinia'
import { makeAxiosFactory } from '../utillites/makeAxiosFactory'

const reportPath = '/admins/report-data'

function localDate(): string {
    const now = new Date()
    const year = now.getFullYear()
    const month = String(now.getMonth() + 1).padStart(2, '0')
    const day = String(now.getDate()).padStart(2, '0')

    return `${year}-${month}-${day}`
}

type ReportFilters = {
    startDate: string
    endDate: string,
    selected_agents: [],
    selected_suppliers: [],
}

type ReportData = {
    summary?: Record<string, any>
    agents?: any[]
    summary_sheet?: Record<string, any>
    suppliers?: any[]
    products?: any[]
    period?: Record<string, any>
    counts?: Record<string, any>
    [key: string]: any
}

export const useReportsStore = defineStore('summary-report', {
    state: () => ({
        report: null as ReportData | null,
        loading: false,
        error: null as string | null,
        requestId: 0,
        filters: {
            startDate: localDate(),
            endDate: localDate(),
        } as ReportFilters,
        activeTab: 'summary' as string,
    }),

    getters: {
        hasReport: (state) => !!state.report,
        summary: (state) => state.report?.summary ?? {},
        agentReports: (state) => Array.isArray(state.report?.agents) ? state.report.agents : [],
        adminReports: (state) => Array.isArray(state.report?.summary_sheet?.admins)
            ? state.report.summary_sheet.admins
            : [],
        supplierItems: (state) => Array.isArray(state.report?.suppliers) ? state.report.suppliers : [],
        productItems: (state) => Array.isArray(state.report?.products) ? state.report.products : [],
    },

    actions: {
        async fetchReport() {
            const startDate = this.filters.startDate
            const endDate = this.filters.endDate

            if (!startDate || !endDate) {
                this.error = 'Укажите начало и конец периода'
                throw new Error(this.error)
            }

            if (startDate > endDate) {
                this.error = 'Дата начала периода не может быть позже даты окончания'
                throw new Error(this.error)
            }

            // Каждый запрос получает свой номер. Только последний запрос
            // имеет право обновлять report, error и loading.
            const currentRequestId = ++this.requestId

            this.loading = true
            this.error = null

            try {
                const payload = { startDate, endDate }
                const response = await makeAxiosFactory('/admins/report-data', 'POST', {
                    startDate: this.filters.startDate,
                    endDate: this.filters.endDate,
                    selected_agents: this.filters.selected_agents || [],
                    selected_suppliers: this.filters.selected_suppliers || [],
                })
                const data = response?.data

                if (!data || typeof data !== 'object' || Array.isArray(data)) {
                    throw new Error('Сервер вернул некорректный формат отчёта')
                }

                if (currentRequestId === this.requestId) {
                    this.report = data
                }

                return data
            } catch (error: any) {
                if (currentRequestId === this.requestId) {
                    this.error =
                        error?.response?.data?.message ||
                        error?.message ||
                        'Не удалось загрузить отчёт'
                }

                throw error
            } finally {
                if (currentRequestId === this.requestId) {
                    this.loading = false
                }
            }
        },

        resetFilters() {
            const today = localDate()

            this.filters = {
                startDate: today,
                endDate: today,
            }

            this.filters.selected_agents = []
            this.filters.selected_suppliers = []
        },

        clearReportError() {
            this.error = null
        },
    },
})
