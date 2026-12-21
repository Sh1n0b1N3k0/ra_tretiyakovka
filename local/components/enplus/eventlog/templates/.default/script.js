(function (global) {
    'use strict';

    const MOSCOW_OFFSET_MS = 3 * 60 * 60 * 1000;
    const SENSITIVE_KEY = /password|passwd|secret|token|api[_-]?key|authorization|cookie|credential/i;

    const component = {
        name: 'EnplusEventLog',
        data: function () {
            return {
                items: [],
                total: 0,
                page: 1,
                limit: 20,
                loaded: false,
                loading: false,
                error: '',
                filters: {
                    operation: '',
                    entity_type: '',
                    entity_id: '',
                    date_from: '',
                    date_to: ''
                },
                operations: [
                    {value: 'create', label: 'Создание'},
                    {value: 'update', label: 'Изменение'},
                    {value: 'cancel', label: 'Отмена'},
                    {value: 'issue', label: 'Выдача'},
                    {value: 'close', label: 'Закрытие'},
                    {value: 'unissue', label: 'Отмена выдачи'},
                    {value: 'unclose', label: 'Отмена закрытия'},
                    {value: 'archive', label: 'Архивирование'},
                    {value: 'restore', label: 'Восстановление'},
                    {value: 'stock_edit', label: 'Изменение остатков'}
                ]
            };
        },
        computed: {
            pageCount: function () {
                return Math.ceil(this.total / this.limit);
            },
            paginationPages: function () {
                const count = this.pageCount;
                if (count === 0) {
                    return [];
                }

                let start = Math.max(1, this.page - 2);
                let end = Math.min(count, this.page + 2);
                if (this.page <= 3) {
                    end = Math.min(count, 5);
                }
                if (this.page >= count - 2) {
                    start = Math.max(1, count - 4);
                }

                const pages = [];
                for (let page = start; page <= end; page++) {
                    pages.push(page);
                }

                return pages;
            }
        },
        mounted: function () {
            this.loadEvents(1);
        },
        methods: {
            buildFilters: function () {
                const filters = {};
                Object.keys(this.filters).forEach(function (key) {
                    const value = String(this.filters[key] || '').trim();
                    if (value !== '') {
                        filters[key] = value;
                    }
                }.bind(this));

                return filters;
            },
            validateFilters: function () {
                const entityId = String(this.filters.entity_id || '').trim();
                if (entityId !== '' && (!/^\d+$/.test(entityId) || Number(entityId) < 1)) {
                    this.error = 'ID объекта должен быть положительным целым числом';
                    return false;
                }
                if (this.filters.date_from && this.filters.date_to
                    && this.filters.date_from > this.filters.date_to
                ) {
                    this.error = 'Дата начала не может быть позже даты окончания';
                    return false;
                }

                return true;
            },
            applyFilters: function () {
                if (this.loading) {
                    return;
                }

                this.error = '';
                if (!this.validateFilters()) {
                    return;
                }

                return this.loadEvents(1);
            },
            resetFilters: function () {
                if (this.loading) {
                    return;
                }

                Object.keys(this.filters).forEach(function (key) {
                    this.filters[key] = '';
                }.bind(this));
                this.error = '';

                return this.loadEvents(1);
            },
            goToPage: function (page) {
                const target = Number(page);
                if (this.loading || !Number.isInteger(target) || target < 1
                    || target > this.pageCount || target === this.page
                ) {
                    return;
                }

                return this.loadEvents(target);
            },
            loadEvents: function (page) {
                if (this.loading) {
                    return;
                }

                const requestedPage = Number(page) || 1;
                const serial = (this._requestSerial || 0) + 1;
                this._requestSerial = serial;
                this.loading = true;
                this.error = '';

                return global.BX.ajax.runAction('enplus:booking.EventLogController.list', {
                    data: {
                        filters: this.buildFilters(),
                        page: requestedPage,
                        limit: this.limit
                    }
                }).then(function (response) {
                    if (serial !== this._requestSerial) {
                        return;
                    }

                    const data = response.data || {};
                    this.items = Array.isArray(data.items) ? data.items : [];
                    this.total = Math.max(0, Number(data.total) || 0);
                    this.page = Math.max(1, Number(data.page) || requestedPage);
                    this.loaded = true;
                    this.loading = false;
                }.bind(this)).catch(function (error) {
                    if (serial !== this._requestSerial) {
                        return;
                    }

                    this.items = [];
                    this.total = 0;
                    this.loaded = true;
                    this.loading = false;
                    this.error = this.errorMessage(error);
                }.bind(this));
            },
            formatTimestamp: function (value) {
                const timestamp = Date.parse(value || '');
                if (!Number.isFinite(timestamp)) {
                    return value ? String(value) : '—';
                }

                const shifted = new Date(timestamp + MOSCOW_OFFSET_MS);
                const pad = function (number) {
                    return String(number).padStart(2, '0');
                };

                return pad(shifted.getUTCDate()) + '.' + pad(shifted.getUTCMonth() + 1) + '.'
                    + shifted.getUTCFullYear() + ' ' + pad(shifted.getUTCHours()) + ':'
                    + pad(shifted.getUTCMinutes()) + ':' + pad(shifted.getUTCSeconds());
            },
            redactSensitive: function (value, key) {
                if (typeof key === 'string' && SENSITIVE_KEY.test(key)) {
                    return '[redacted]';
                }
                if (Array.isArray(value)) {
                    return value.map(function (item) {
                        return this.redactSensitive(item);
                    }.bind(this));
                }
                if (value && typeof value === 'object') {
                    const result = {};
                    Object.keys(value).forEach(function (childKey) {
                        result[childKey] = this.redactSensitive(value[childKey], childKey);
                    }.bind(this));

                    return result;
                }

                return value;
            },
            formatJson: function (value) {
                if (value === null || typeof value === 'undefined' || value === '') {
                    return '—';
                }

                const redacted = this.redactSensitive(value);
                if (typeof redacted === 'string') {
                    return redacted;
                }

                try {
                    const json = JSON.stringify(redacted);
                    return typeof json === 'undefined' ? '—' : json;
                } catch (error) {
                    return '[Недоступные данные]';
                }
            },
            operationLabel: function (operation) {
                const config = this.operations.find(function (item) {
                    return item.value === operation;
                });

                return config ? config.label : String(operation || '—');
            },
            actorLabel: function (item) {
                if (Number(item.actor_id) === 0) {
                    return 'Система';
                }

                return item.actor_name || '#' + item.actor_id;
            },
            roleLabel: function (role) {
                const roles = {
                    R1: 'Сотрудник (R1)',
                    R2: 'Администратор (R2)',
                    system: 'Система'
                };

                return roles[role] || String(role || '—');
            },
            entityLabel: function (item) {
                const entities = {booking: 'Бронь', stock: 'Остаток'};
                const entity = entities[item.entity_type] || String(item.entity_type || 'Объект');

                return entity + ' #' + item.entity_id;
            },
            errorMessage: function (error) {
                if (error && error.errors && error.errors[0] && error.errors[0].message) {
                    return error.errors[0].message;
                }

                return error && error.message ? error.message : 'Не удалось загрузить журнал событий';
            }
        },
        template: `
            <div class="eventlog enplus-ui" :aria-busy="loading ? 'true' : 'false'">
                <h2 class="h3">Журнал событий</h2>
                <form class="eventlog__filters" aria-label="Фильтры журнала" @submit.prevent="applyFilters">
                    <div class="a-control a-control--default">
                        <span class="a-control__label">Тип операции</span>
                        <label class="a-control__inner-wrapper">
                            <select class="a-input a-input__target eventlog__operation" v-model="filters.operation">
                                <option value="">Все операции</option>
                                <option v-for="operation in operations" :key="operation.value" :value="operation.value">
                                    {{ operation.label }}
                                </option>
                            </select>
                        </label>
                    </div>
                    <div class="a-control a-control--default">
                        <span class="a-control__label">Тип объекта</span>
                        <label class="a-control__inner-wrapper">
                            <select class="a-input a-input__target eventlog__entity-type" v-model="filters.entity_type">
                                <option value="">Все объекты</option>
                                <option value="booking">Бронь</option>
                                <option value="stock">Остаток</option>
                            </select>
                        </label>
                    </div>
                    <div class="a-control a-control--default">
                        <span class="a-control__label">ID объекта</span>
                        <label class="a-control__inner-wrapper">
                            <input
                                class="a-input a-input__target eventlog__entity-id"
                                type="number"
                                min="1"
                                step="1"
                                inputmode="numeric"
                                v-model="filters.entity_id"
                            >
                        </label>
                    </div>
                    <div class="a-control a-control--default">
                        <span class="a-control__label">Дата с</span>
                        <label class="a-control__inner-wrapper">
                            <input class="a-input a-input__target eventlog__date-from" type="date" v-model="filters.date_from">
                        </label>
                    </div>
                    <div class="a-control a-control--default">
                        <span class="a-control__label">Дата по</span>
                        <label class="a-control__inner-wrapper">
                            <input class="a-input a-input__target eventlog__date-to" type="date" v-model="filters.date_to">
                        </label>
                    </div>
                    <div class="eventlog__filter-actions">
                        <button
                            type="submit"
                            class="a-button a-button--accent a-button--big eventlog__button eventlog__button--primary eventlog__apply"
                            :disabled="loading"
                        ><span class="a-button__label">Применить</span></button>
                        <button
                            type="button"
                            class="a-button a-button--stroke a-button--big eventlog__button eventlog__reset"
                            :disabled="loading"
                            @click="resetFilters"
                        ><span class="a-button__label">Сбросить</span></button>
                    </div>
                </form>
                <p class="eventlog__loading enplus-state--muted" role="status" v-if="loading">Загрузка событий…</p>
                <div class="a-card a-card--main-page eventlog__error enplus-state--error" role="alert" v-if="error">
                    <p>{{ error }}</p>
                    <button type="button" class="a-button a-button--stroke-accent a-button--big eventlog__button eventlog__retry" @click="loadEvents(page)">
                        <span class="a-button__label">Повторить</span>
                    </button>
                </div>
                <p class="eventlog__total enplus-state--muted" aria-live="polite" v-if="loaded && !error">
                    Всего событий: {{ total }}
                </p>
                <p class="a-card a-card--main-page eventlog__empty enplus-state--muted" role="status" v-if="loaded && !loading && !error && items.length === 0">
                    События не найдены
                </p>
                <div
                    class="a-card eventlog__table-wrap"
                    role="region"
                    aria-label="Таблица журнала событий"
                    tabindex="0"
                    v-if="items.length"
                >
                    <table class="eventlog__table">
                        <caption class="eventlog__sr-only">Журнал событий, дата и время указаны по МСК</caption>
                        <thead>
                        <tr>
                            <th scope="col">Время МСК</th>
                            <th scope="col">Инициатор</th>
                            <th scope="col">Роль</th>
                            <th scope="col">Операция</th>
                            <th scope="col">Объект</th>
                            <th scope="col">Было → Стало</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr v-for="item in items" :key="item.id" :data-event-id="item.id">
                            <th scope="row">{{ formatTimestamp(item.timestamp) }}</th>
                            <td>{{ actorLabel(item) }}</td>
                            <td>
                                <span class="a-tag a-tag--mini enplus-pill" :class="item.actor_role === 'R2' ? 'enplus-status--success' : (item.actor_role === 'system' ? 'enplus-status--warning' : 'enplus-status--muted')">
                                    <span class="a-tag__label">{{ roleLabel(item.actor_role) }}</span>
                                </span>
                            </td>
                            <td><span class="a-tag a-tag--mini enplus-pill enplus-status--muted"><span class="a-tag__label">{{ operationLabel(item.operation) }}</span></span></td>
                            <td>{{ entityLabel(item) }}</td>
                            <td>
                                <div class="eventlog__change">
                                    <pre class="eventlog__json eventlog__json--old">{{ formatJson(item.old_data) }}</pre>
                                    <span class="eventlog__arrow" aria-hidden="true">→</span>
                                    <pre class="eventlog__json eventlog__json--new">{{ formatJson(item.new_data) }}</pre>
                                </div>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </div>
                <nav class="eventlog__pagination" aria-label="Пагинация журнала" v-if="loaded && !error && total > 0">
                    <button
                        type="button"
                        class="a-button a-button--stroke a-button--medium eventlog__button eventlog__prev"
                        aria-label="Предыдущая страница"
                        :disabled="loading || page <= 1"
                        @click="goToPage(page - 1)"
                    ><span class="a-button__label">Назад</span></button>
                    <button
                        v-for="pageNumber in paginationPages"
                        :key="pageNumber"
                        type="button"
                        class="a-button a-button--medium eventlog__button eventlog__page"
                        :class="{'a-button--accent eventlog__page--current': pageNumber === page, 'a-button--stroke': pageNumber !== page}"
                        :aria-label="'Страница ' + pageNumber"
                        :aria-current="pageNumber === page ? 'page' : null"
                        :disabled="loading"
                        @click="goToPage(pageNumber)"
                    ><span class="a-button__label">{{ pageNumber }}</span></button>
                    <button
                        type="button"
                        class="a-button a-button--stroke a-button--medium eventlog__button eventlog__next"
                        aria-label="Следующая страница"
                        :disabled="loading || page >= pageCount"
                        @click="goToPage(page + 1)"
                    ><span class="a-button__label">Вперёд</span></button>
                    <span class="eventlog__page-status enplus-state--muted">Страница {{ page }} из {{ pageCount }}</span>
                </nav>
            </div>
        `
    };

    function resolveVueConstructor() {
        const globalVue = global.Vue;
        const globalVueIsCompatible = globalVue && (
            typeof globalVue.version === 'undefined'
            || (typeof globalVue.version === 'string' && globalVue.version.startsWith('2.'))
        );
        return globalVueIsCompatible ? globalVue : (global.BX && (global.BX.VueVendorV2 || global.BX.VueVendor)) || null;
    }

    function mount(root) {
        return new (resolveVueConstructor())({
            render: function (createElement) {
                return createElement(component);
            }
        }).$mount(root);
    }

    const api = {component: component, mount: mount, resolveVueConstructor: resolveVueConstructor};

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }

    global.EnplusEventLog = api;

    function initializeComponents() {
        const VueConstructor = resolveVueConstructor();
        if (!VueConstructor) {
            return;
        }
        VueConstructor.component('enplus-eventlog', component);
        if (global.BX && global.document) {
            global.BX.ready(function () {
                Array.prototype.forEach.call(global.document.querySelectorAll('[data-eventlog]'), function (root) {
                    return mount(root);
                });
            });
        }
    }

    if (!resolveVueConstructor() && global.BX && typeof global.BX.loadExt === 'function') {
        global.BX.loadExt('ui.vue').then(initializeComponents);
    } else {
        initializeComponents();
    }
})(typeof window !== 'undefined' ? window : globalThis);
