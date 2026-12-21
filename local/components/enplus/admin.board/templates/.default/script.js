(function (global) {
    'use strict';

    const MOSCOW_OFFSET_MS = 3 * 60 * 60 * 1000;
    const DAY_MS = 24 * 60 * 60 * 1000;

    const component = {
        name: 'EnplusAdminBoard',
        props: {
            initialAccess: {
                type: Object,
                default: function () {
                    return {role: 'anonymous', userId: 0, permissions: {}};
                }
            }
        },
        data: function () {
            const initialAccess = this.initialAccess || {};
            return {
                uiAccess: {
                    role: String(initialAccess.role || 'anonymous'),
                    userId: Number(initialAccess.userId) || 0,
                    permissions: initialAccess.permissions && typeof initialAccess.permissions === 'object'
                        ? initialAccess.permissions
                        : {}
                },
                columns: {new: [], issued: [], done: []},
                columnsConfig: [
                    {status: 'new', title: 'Новые'},
                    {status: 'issued', title: 'Выдано'},
                    {status: 'done', title: 'Готово или отмена'}
                ],
                loading: false,
                loaded: false,
                operationId: null,
                operationAction: '',
                error: '',
                success: '',
                serverOffset: 0,
                slaNow: Date.now(),
                returnToday: '',
                employeeFormOpen: false,
                employeeQuery: '',
                employeeResults: [],
                employeeSelected: null,
                employeeSearchState: 'idle',
                employeeSearchError: '',
                employeeFallback: false,
                manualEmployeeName: '',
                manualEmployeeEmail: '',
                employeeDateFrom: '',
                employeeDateTo: '',
                employeeCardQty: 1,
                employeeCreateState: 'idle',
                employeeCreateMessage: '',
                activeColumn: 'new',
                mobileBoard: false
            };
        },
        mounted: function () {
            if (!this.can('admin_workspace')) {
                this.loaded = true;
                return;
            }

            this.bindBoardViewport();
            this.bindBoardTouchEvents();
            this.loadBoard().catch(function () {});
            this.startSlaTimer();
            this.syncReturnToday();
            this.startReturnTodayTimer();
        },
        beforeDestroy: function () {
            this.unbindBoardViewport();
            this.unbindBoardTouchEvents();
            this.stopSlaTimer();
            this.stopReturnTodayTimer();
            if (this._employeeSearchTimer) {
                global.clearTimeout(this._employeeSearchTimer);
                this._employeeSearchTimer = null;
            }
        },
        methods: {
            can: function (permission) {
                return this.uiAccess.permissions[permission] === true;
            },
            boardTabId: function (status) {
                return 'admin-board-' + (this._uid || 'board') + '-tab-' + status;
            },
            boardPanelId: function (status) {
                return 'admin-board-' + (this._uid || 'board') + '-panel-' + status;
            },
            selectColumn: function (status, focusTab) {
                if (!this.columnsConfig.some(function (column) {
                    return column.status === status;
                })) {
                    return;
                }

                this.activeColumn = status;
                if (focusTab && this.$nextTick) {
                    this.$nextTick(function () {
                        const tab = this.$el && this.$el.querySelector('[data-board-tab="' + status + '"]');
                        if (tab) {
                            tab.focus();
                        }
                    }.bind(this));
                }
            },
            onBoardTabKeydown: function (event, index) {
                const keys = ['ArrowRight', 'ArrowLeft', 'Home', 'End'];
                if (keys.indexOf(event.key) === -1) {
                    return;
                }

                event.preventDefault();
                let nextIndex = index;
                if (event.key === 'ArrowRight') {
                    nextIndex = (index + 1) % this.columnsConfig.length;
                } else if (event.key === 'ArrowLeft') {
                    nextIndex = (index - 1 + this.columnsConfig.length) % this.columnsConfig.length;
                } else if (event.key === 'Home') {
                    nextIndex = 0;
                } else if (event.key === 'End') {
                    nextIndex = this.columnsConfig.length - 1;
                }

                this.selectColumn(this.columnsConfig[nextIndex].status, true);
            },
            bindBoardViewport: function () {
                if (typeof global.matchMedia !== 'function') {
                    this.mobileBoard = false;
                    return;
                }

                this._boardMediaQuery = global.matchMedia('(max-width: 767px)');
                this._boardViewportHandler = function (event) {
                    this.mobileBoard = event.matches;
                }.bind(this);
                this.mobileBoard = this._boardMediaQuery.matches;
                if (typeof this._boardMediaQuery.addEventListener === 'function') {
                    this._boardMediaQuery.addEventListener('change', this._boardViewportHandler);
                } else {
                    this._boardMediaQuery.addListener(this._boardViewportHandler);
                }
            },
            unbindBoardViewport: function () {
                if (!this._boardMediaQuery || !this._boardViewportHandler) {
                    return;
                }

                if (typeof this._boardMediaQuery.removeEventListener === 'function') {
                    this._boardMediaQuery.removeEventListener('change', this._boardViewportHandler);
                } else {
                    this._boardMediaQuery.removeListener(this._boardViewportHandler);
                }
                this._boardMediaQuery = null;
                this._boardViewportHandler = null;
            },
            bindBoardTouchEvents: function () {
                const target = this.$el && this.$el.querySelector('.admin-board__columns');
                if (!target || this._boardTouchTarget) {
                    return;
                }

                this._boardTouchTarget = target;
                this._boardTouchStartHandler = this.onBoardTouchStart.bind(this);
                this._boardTouchEndHandler = this.onBoardTouchEnd.bind(this);
                this._boardTouchCancelHandler = this.onBoardTouchCancel.bind(this);
                target.addEventListener('touchstart', this._boardTouchStartHandler, {passive: true});
                target.addEventListener('touchend', this._boardTouchEndHandler, {passive: true});
                target.addEventListener('touchcancel', this._boardTouchCancelHandler, {passive: true});
            },
            unbindBoardTouchEvents: function () {
                if (!this._boardTouchTarget) {
                    return;
                }

                this._boardTouchTarget.removeEventListener('touchstart', this._boardTouchStartHandler);
                this._boardTouchTarget.removeEventListener('touchend', this._boardTouchEndHandler);
                this._boardTouchTarget.removeEventListener('touchcancel', this._boardTouchCancelHandler);
                this._boardTouchTarget = null;
                this._boardTouchStartHandler = null;
                this._boardTouchEndHandler = null;
                this._boardTouchCancelHandler = null;
                this._boardTouch = null;
            },
            onBoardTouchStart: function (event) {
                const target = event.target;
                const interactive = target && typeof target.closest === 'function'
                    && target.closest('button, input, select, textarea, a, [role="button"]');
                if (!this.mobileBoard || !event.touches || event.touches.length !== 1 || interactive) {
                    this._boardTouch = null;
                    return;
                }

                this._boardTouch = {x: event.touches[0].clientX, y: event.touches[0].clientY};
            },
            onBoardTouchEnd: function (event) {
                const start = this._boardTouch;
                this._boardTouch = null;
                if (!this.mobileBoard || !start || !event.changedTouches || !event.changedTouches.length) {
                    return;
                }

                const deltaX = event.changedTouches[0].clientX - start.x;
                const deltaY = event.changedTouches[0].clientY - start.y;
                if (Math.abs(deltaX) < 50 || Math.abs(deltaX) <= Math.abs(deltaY) * 1.25) {
                    return;
                }

                const currentIndex = this.columnsConfig.findIndex(function (column) {
                    return column.status === this.activeColumn;
                }.bind(this));
                const direction = deltaX < 0 ? 1 : -1;
                const nextIndex = Math.max(0, Math.min(this.columnsConfig.length - 1, currentIndex + direction));
                this.selectColumn(this.columnsConfig[nextIndex].status, false);
            },
            onBoardTouchCancel: function () {
                this._boardTouch = null;
            },
            onEmployeeQueryInput: function () {
                this.employeeSelected = null;
                this.employeeFallback = false;
                this.employeeSearchError = '';
                if (this._employeeSearchTimer) {
                    global.clearTimeout(this._employeeSearchTimer);
                    this._employeeSearchTimer = null;
                }

                const query = String(this.employeeQuery || '').trim();
                if (query.length < 2) {
                    this.employeeResults = [];
                    this.employeeSearchState = 'idle';
                    return;
                }

                this.employeeSearchState = 'debounce';
                this._employeeSearchTimer = global.setTimeout(function () {
                    this._employeeSearchTimer = null;
                    this.searchEmployees(query);
                }.bind(this), 400);
            },
            searchEmployees: function (query) {
                const serial = (this._employeeSearchSerial || 0) + 1;
                this._employeeSearchSerial = serial;
                this.employeeSearchState = 'loading';
                this.employeeSearchError = '';

                return global.BX.ajax.runAction('enplus:booking.UserController.search', {data: {q: query}})
                    .then(function (response) {
                        if (serial !== this._employeeSearchSerial) {
                            return;
                        }
                        this.employeeResults = response.data.items || [];
                        this.employeeSearchState = this.employeeResults.length ? 'success' : 'empty';
                    }.bind(this))
                    .catch(function (error) {
                        if (serial !== this._employeeSearchSerial) {
                            return;
                        }
                        this.employeeResults = [];
                        this.employeeSearchState = 'error';
                        this.employeeSearchError = this.errorMessage(error);
                        this.employeeFallback = this.isEmployeeSearchUnavailable(error);
                    }.bind(this));
            },
            isEmployeeSearchUnavailable: function (error) {
                const status = Number((error && (error.status || error.httpStatus))
                    || (error && error.xhr && error.xhr.status)
                    || (error && error.response && error.response.status)
                    || 0);
                const code = error && error.errors && error.errors[0] && error.errors[0].code;
                const message = String(error && error.message || '').toLowerCase();

                return code === 'ORGSTRUCT_UNAVAILABLE' || status === 408 || status >= 500
                    || Boolean(error && error.timeout) || message.indexOf('timeout') !== -1;
            },
            selectEmployee: function (employee) {
                this.employeeSelected = employee;
                this.employeeQuery = employee.label;
                this.employeeResults = [];
                this.employeeSearchState = 'selected';
                this.employeeFallback = false;
            },
            createForEmployee: function () {
                if (!this.employeeSelected || this.employeeCreateState === 'saving') {
                    return;
                }

                this.employeeCreateState = 'saving';
                this.employeeCreateMessage = '';
                return global.BX.ajax.runAction('enplus:booking.BookingController.create', {
                    data: {
                        date_from: this.employeeDateFrom,
                        date_to: this.employeeDateTo,
                        card_qty: Number(this.employeeCardQty),
                        owner_id: this.employeeSelected.id
                    }
                }).then(function (response) {
                    this.employeeCreateState = 'success';
                    this.employeeCreateMessage = 'Создана бронь #' + response.data.bookingId
                        + ' для ' + this.employeeSelected.name;
                    return this.loadBoard();
                }.bind(this)).catch(function (error) {
                    this.employeeCreateState = 'error';
                    this.employeeCreateMessage = this.errorMessage(error);
                }.bind(this));
            },
            loadBoard: function () {
                const serial = (this._requestSerial || 0) + 1;
                this._requestSerial = serial;
                this.loading = true;
                this.error = '';

                return global.BX.ajax.runAction('enplus:booking.BookingController.adminList').then(function (response) {
                    if (serial !== this._requestSerial) {
                        return;
                    }

                    this.syncServerTime(response.data.server_time);
                    this.columns = {
                        new: response.data.new || [],
                        issued: response.data.issued || [],
                        done: response.data.done || []
                    };
                    this.loaded = true;
                    this.loading = false;
                }.bind(this)).catch(function (error) {
                    if (serial === this._requestSerial) {
                        this.loading = false;
                        this.error = this.errorMessage(error);
                    }

                    throw error;
                }.bind(this));
            },
            syncServerTime: function (serverTime) {
                const parsed = Date.parse(serverTime || '');
                this.serverOffset = Number.isFinite(parsed) ? parsed - Date.now() : 0;
                this.slaNow = this.serverNow();
                this.syncReturnToday();

                if (this._returnTodayTimer) {
                    this.stopReturnTodayTimer();
                    this.startReturnTodayTimer();
                }
            },
            serverNow: function () {
                return Date.now() + this.serverOffset;
            },
            mskDate: function (timestamp) {
                const shifted = new Date(timestamp + MOSCOW_OFFSET_MS);
                const month = String(shifted.getUTCMonth() + 1).padStart(2, '0');
                const day = String(shifted.getUTCDate()).padStart(2, '0');

                return shifted.getUTCFullYear() + '-' + month + '-' + day;
            },
            syncReturnToday: function () {
                this.returnToday = this.mskDate(this.serverNow());
            },
            millisecondsToMoscowMidnight: function (timestamp) {
                const shifted = new Date(timestamp + MOSCOW_OFFSET_MS);
                const elapsed = ((shifted.getUTCHours() * 60 + shifted.getUTCMinutes()) * 60
                    + shifted.getUTCSeconds()) * 1000 + shifted.getUTCMilliseconds();

                return Math.max(1, DAY_MS - elapsed);
            },
            startReturnTodayTimer: function () {
                if (this._returnTodayTimer) {
                    return;
                }

                const delay = this.millisecondsToMoscowMidnight(this.serverNow());
                this._returnTodayTimer = global.setTimeout(function () {
                    this._returnTodayTimer = null;
                    this.syncReturnToday();
                    this.startReturnTodayTimer();
                }.bind(this), delay);
            },
            stopReturnTodayTimer: function () {
                if (this._returnTodayTimer) {
                    global.clearTimeout(this._returnTodayTimer);
                    this._returnTodayTimer = null;
                }
            },
            isReturnToday: function (item) {
                const returnDate = item.return_date || item.returnDate || '';

                return item.status === 'issued' && returnDate === this.returnToday;
            },
            startSlaTimer: function () {
                if (this._slaTimer) {
                    return;
                }

                this._slaTimer = global.setInterval(function () {
                    this.slaNow = this.serverNow();
                }.bind(this), 300000);
            },
            stopSlaTimer: function () {
                if (this._slaTimer) {
                    global.clearInterval(this._slaTimer);
                    this._slaTimer = null;
                }
            },
            isSlaOverdue: function (item) {
                if (item.status !== 'new') {
                    return false;
                }

                const createdAt = Date.parse(item.created_at || item.createdAt || '');

                return Number.isFinite(createdAt) && this.slaNow - createdAt > 86400000;
            },
            runOperation: function (action, item) {
                if (this.operationId !== null || this.loading) {
                    return;
                }

                return this.confirmAction(
                    this.confirmationText(action, item),
                    function () {
                        return this.performOperation(action, item);
                    }.bind(this)
                );
            },
            performOperation: function (action, item) {
                if (this.operationId !== null) {
                    return;
                }

                const actions = {
                    issue: 'enplus:booking.AdminController.issue',
                    close: 'enplus:booking.AdminController.close',
                    cancel: 'enplus:booking.BookingController.cancel',
                    unissue: 'enplus:booking.AdminController.unissue',
                    unclose: 'enplus:booking.AdminController.unclose'
                };

                if (!actions[action]) {
                    throw new Error('Unknown board operation');
                }

                this.operationId = item.id;
                this.operationAction = action;
                this.error = '';
                this.success = '';

                return global.BX.ajax.runAction(actions[action], {
                    data: {id: item.id}
                }).then(function () {
                    return this.loadBoard();
                }.bind(this)).then(function () {
                    this.success = this.successText(action);
                    this.operationId = null;
                    this.operationAction = '';
                }.bind(this)).catch(function (error) {
                    this.operationId = null;
                    this.operationAction = '';
                    this.error = this.errorMessage(error);
                }.bind(this));
            },
            confirmAction: function (message, onConfirm) {
                if (typeof global.BX.confirm === 'function') {
                    let called = false;
                    const callback = function () {
                        if (called) {
                            return;
                        }
                        called = true;
                        onConfirm();
                    };
                    const result = global.BX.confirm(message, callback);

                    if (result === true) {
                        callback();
                    } else if (result && typeof result.then === 'function') {
                        result.then(function (confirmed) {
                            if (confirmed) {
                                callback();
                            }
                        });
                    }

                    return result;
                }

                return global.BX.UI.Dialogs.MessageBox.confirm(message, onConfirm);
            },
            columnItems: function (status) {
                const items = (this.columns[status] || []).slice();

                items.sort(function (left, right) {
                    let leftValue;
                    let rightValue;
                    let direction = 1;

                    if (status === 'new') {
                        leftValue = left.date_from;
                        rightValue = right.date_from;
                    } else if (status === 'issued') {
                        leftValue = left.return_date;
                        rightValue = right.return_date;
                    } else {
                        leftValue = left.updated_at || left.created_at || '';
                        rightValue = right.updated_at || right.created_at || '';
                        direction = -1;
                    }

                    if (leftValue === rightValue) {
                        return status === 'done' ? right.id - left.id : left.id - right.id;
                    }

                    return leftValue < rightValue ? -direction : direction;
                });

                return items;
            },
            isOverdue: function (item) {
                const overdue = item.is_overdue ?? item.isOverdue ?? 'N';

                return item.status === 'issued' && (overdue === true || overdue === 'Y');
            },
            formatDate: function (value) {
                if (!value) {
                    return '—';
                }

                return value.slice(8, 10) + '.' + value.slice(5, 7) + '.' + value.slice(0, 4);
            },
            formatDateTime: function (value) {
                if (!value) {
                    return '—';
                }

                const match = String(value).match(/^(\d{4})-(\d{2})-(\d{2})[T\s](\d{2}):(\d{2})/);

                return match
                    ? match[3] + '.' + match[2] + '.' + match[1] + ' ' + match[4] + ':' + match[5]
                    : String(value);
            },
            statusTitle: function (status) {
                return status === 'closed' ? 'Закрыта' : 'Отменена';
            },
            confirmationText: function (action, item) {
                const actions = {
                    issue: 'Выдать карты по брони #' + item.id + '?',
                    close: 'Закрыть бронь #' + item.id + ' и принять возврат?',
                    cancel: 'Отменить бронь #' + item.id + '?',
                    unissue: 'Вернуть заявку в «Новые»?',
                    unclose: 'Вернуть в «Выдано»?'
                };

                return actions[action];
            },
            successText: function (action) {
                const messages = {
                    issue: 'Карты выданы',
                    close: 'Бронь закрыта',
                    cancel: 'Бронь отменена',
                    unissue: 'Выдача отменена',
                    unclose: 'Закрытие отменено'
                };

                return messages[action];
            },
            errorMessage: function (error) {
                if (error && error.errors && error.errors[0] && error.errors[0].message) {
                    return error.errors[0].message;
                }

                return error && error.message ? error.message : 'Ошибка выполнения операции';
            }
        },
        template: `
            <div class="admin-board enplus-ui" v-if="can('admin_workspace')">
                <h2>Рабочее место администратора</h2>
                <button
                    type="button"
                    class="a-button a-button--accent a-button--big admin-board__button admin-board__employee-tab"
                    data-role-required="R2"
                    v-if="can('booking_create_for_other')"
                    @click="employeeFormOpen = !employeeFormOpen"
                ><span class="a-button__label">Забронировать за сотрудника</span></button>
                <section class="a-card a-card--main-page admin-board__employee-form" v-if="can('booking_create_for_other') && employeeFormOpen">
                    <h3>Забронировать за сотрудника</h3>
                    <div class="a-control a-control--default admin-board__employee-control">
                        <label class="a-control__label" for="employee-search-input">Сотрудник</label>
                        <label class="a-control__inner-wrapper" for="employee-search-input">
                            <input
                                id="employee-search-input"
                                class="a-input a-input__target admin-board__employee-search"
                                type="search"
                                autocomplete="off"
                                placeholder="ФИО, email или подразделение"
                                v-model="employeeQuery"
                                @input="onEmployeeQueryInput"
                            >
                        </label>
                    </div>
                    <p v-if="employeeSearchState === 'debounce' || employeeSearchState === 'loading'">
                        Поиск сотрудников…
                    </p>
                    <p v-if="employeeSearchState === 'empty'">Не найдено</p>
                    <p class="admin-board__error enplus-state--error" role="alert" v-if="employeeSearchError">
                        {{ employeeSearchError }}
                    </p>
                    <ul class="admin-board__employee-results" v-if="employeeResults.length">
                        <li v-for="employee in employeeResults" :key="employee.id">
                            <button type="button" class="a-button a-button--stroke a-button--medium admin-board__employee-option" @click="selectEmployee(employee)">
                                <span class="a-button__label">{{ employee.label }}<span v-if="employee.department"> · {{ employee.department }}</span></span>
                            </button>
                        </li>
                    </ul>
                    <div class="admin-board__employee-fallback" v-if="employeeFallback">
                        <p>Поиск сотрудников недоступен. Введите данные вручную.</p>
                        <div class="a-control a-control--default">
                            <span class="a-control__label">ФИО</span>
                            <label class="a-control__inner-wrapper">
                                <input
                                    class="a-input a-input__target admin-board__manual-name"
                                    type="text"
                                    required
                                    v-model="manualEmployeeName"
                                >
                            </label>
                        </div>
                        <div class="a-control a-control--default">
                            <span class="a-control__label">Email</span>
                            <label class="a-control__inner-wrapper">
                                <input
                                    class="a-input a-input__target admin-board__manual-email"
                                    type="email"
                                    required
                                    v-model="manualEmployeeEmail"
                                >
                            </label>
                        </div>
                    </div>
                    <div class="admin-board__employee-booking" v-if="employeeSelected">
                        <p>Владелец: {{ employeeSelected.label }}</p>
                        <div class="a-control a-control--default">
                            <span class="a-control__label">Дата начала</span>
                            <label class="a-control__inner-wrapper"><input class="a-input a-input__target" type="date" aria-label="Дата начала" v-model="employeeDateFrom"></label>
                        </div>
                        <div class="a-control a-control--default">
                            <span class="a-control__label">Дата окончания</span>
                            <label class="a-control__inner-wrapper"><input class="a-input a-input__target" type="date" aria-label="Дата окончания" v-model="employeeDateTo"></label>
                        </div>
                        <div class="a-control a-control--default">
                            <span class="a-control__label">Количество карт</span>
                            <label class="a-control__inner-wrapper">
                                <input
                                    class="a-input a-input__target"
                                    type="number"
                                    min="1"
                                    aria-label="Количество карт"
                                    v-model.number="employeeCardQty"
                                >
                            </label>
                        </div>
                        <button
                            type="button"
                            class="a-button a-button--accent a-button--big admin-board__button admin-board__button--primary admin-board__employee-create"
                            :disabled="employeeCreateState === 'saving'"
                            @click="createForEmployee"
                        ><span class="a-button__label">Создать бронь</span></button>
                    </div>
                    <p role="status" :data-state="employeeCreateState">{{ employeeCreateMessage }}</p>
                </section>
                <p v-if="loading && !loaded">Загрузка заявок…</p>
                <p class="admin-board__error enplus-state--error" role="alert" v-if="error">{{ error }}</p>
                <p class="admin-board__success enplus-state--success" role="status" v-if="success">{{ success }}</p>
                <div class="admin-board__tabs" role="tablist" aria-label="Колонки заявок">
                    <button
                        v-for="(column, index) in columnsConfig"
                        :key="column.status"
                        type="button"
                        class="a-button a-button--medium admin-board__button admin-board__tab"
                        :class="{'a-button--accent admin-board__tab--active': activeColumn === column.status, 'a-button--stroke': activeColumn !== column.status}"
                        :id="boardTabId(column.status)"
                        :data-board-tab="column.status"
                        role="tab"
                        :aria-selected="activeColumn === column.status ? 'true' : 'false'"
                        :aria-controls="boardPanelId(column.status)"
                        :tabindex="activeColumn === column.status ? 0 : -1"
                        @click="selectColumn(column.status, false)"
                        @keydown="onBoardTabKeydown($event, index)"
                    ><span class="a-button__label">{{ column.title }} ({{ columnItems(column.status).length }})</span></button>
                </div>
                <div class="admin-board__columns">
                    <section
                        v-for="column in columnsConfig"
                        :key="column.status"
                        class="a-card board-col"
                        :class="{'board-col--active': activeColumn === column.status}"
                        :id="boardPanelId(column.status)"
                        :data-status="column.status"
                        role="tabpanel"
                        :aria-labelledby="boardTabId(column.status)"
                        :aria-hidden="mobileBoard && activeColumn !== column.status ? 'true' : null"
                    >
                        <header class="admin-board__column-header">
                            <h3>{{ column.title }}</h3>
                            <span class="a-tag a-tag--mini enplus-pill enplus-status--muted"><span class="a-tag__label">{{ columnItems(column.status).length }}</span></span>
                        </header>
                        <article
                            v-for="item in columnItems(column.status)"
                            :key="item.id"
                            class="a-card a-card--main-page board-card"
                            :class="{processing: operationId === item.id, 'sla-overdue': column.status === 'new' && isSlaOverdue(item), 'return-today': column.status === 'issued' && isReturnToday(item)}"
                            :data-booking-id="item.id"
                        >
                            <h4>Владелец: {{ item.owner_name || '#' + item.owner_id }}</h4>
                            <p
                                v-if="column.status === 'new' && isSlaOverdue(item)"
                                class="a-tag a-tag--mini enplus-pill enplus-status--warning admin-board__sla"
                                role="note"
                                aria-label="Заявка ожидает обработки больше 24 часов"
                            >
                                <svg class="a-tag__icon sla-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                                    <circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"></circle>
                                    <path d="M12 7v5l3 2" fill="none" stroke="currentColor" stroke-width="2"></path>
                                </svg>
                                <span class="a-tag__label">&gt;24 ч</span>
                            </p>
                            <p
                                v-if="column.status === 'issued' && isReturnToday(item)"
                                class="a-tag a-tag--mini enplus-pill enplus-status--return-today admin-board__return-today"
                                role="note"
                            ><span class="a-tag__label">Возврат сегодня</span></p>
                            <p
                                v-if="column.status === 'issued' && isOverdue(item)"
                                class="a-tag a-tag--mini enplus-pill enplus-status--overdue overdue-badge"
                                role="note"
                                :aria-label="'Просрочена, дата возврата ' + formatDate(item.return_date)"
                            ><span class="a-tag__label">Просрочена · {{ formatDate(item.return_date) }}</span></p>
                            <p v-if="item.owner_email" class="admin-board__muted enplus-state--muted">{{ item.owner_email }}</p>
                            <p>
                                {{ formatDate(item.date_from) }} — {{ formatDate(item.date_to) }}
                                · {{ item.card_qty }} карт
                            </p>
                            <p>Возврат: {{ formatDate(item.return_date) }}</p>
                            <p v-if="item.initiator_id !== item.owner_id" class="admin-board__muted enplus-state--muted">
                                Инициатор: {{ item.initiator_name || '#' + item.initiator_id }}
                            </p>
                            <p class="admin-board__muted enplus-state--muted">Создана: {{ formatDateTime(item.created_at) }}</p>
                            <p v-if="item.issued_at">Выдана: {{ formatDateTime(item.issued_at) }}</p>
                            <p v-if="item.returned_at">Возвращена: {{ formatDateTime(item.returned_at) }}</p>
                            <p v-if="column.status === 'done'" class="a-tag a-tag--mini enplus-pill" :class="item.status === 'closed' ? 'enplus-status--closed' : 'enplus-status--cancelled'"><span class="a-tag__label">Статус: {{ statusTitle(item.status) }}</span></p>
                            <div class="admin-board__actions" v-if="column.status === 'done' && item.status === 'closed'">
                                <button
                                    type="button"
                                    class="a-button a-button--stroke a-button--big admin-board__button admin-board__unclose"
                                    data-role-required="R2"
                                    v-if="can('booking_unclose')"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('unclose', item)"
                                ><span class="a-button__label">{{ operationId === item.id && operationAction === 'unclose' ? 'Отмена…' : 'Отмена закрытия' }}</span></button>
                            </div>
                            <div class="admin-board__actions" v-if="column.status === 'new'">
                                <button
                                    type="button"
                                    class="a-button a-button--accent a-button--big admin-board__button admin-board__button--primary admin-board__issue"
                                    data-role-required="R2"
                                    v-if="can('booking_issue')"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('issue', item)"
                                ><span class="a-button__label">{{ operationId === item.id && operationAction === 'issue' ? 'Выдача…' : 'Выдать' }}</span></button>
                                <button
                                    type="button"
                                    class="a-button a-button--stroke a-button--big admin-board__button admin-board__cancel"
                                    data-role-required="R2"
                                    v-if="can('booking_cancel')"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('cancel', item)"
                                ><span class="a-button__label">Отменить</span></button>
                            </div>
                            <div class="admin-board__actions" v-if="column.status === 'issued'">
                                <button
                                    type="button"
                                    class="a-button a-button--accent a-button--big admin-board__button admin-board__button--primary admin-board__close"
                                    data-role-required="R2"
                                    v-if="can('booking_close')"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('close', item)"
                                ><span class="a-button__label">{{ operationId === item.id && operationAction === 'close' ? 'Закрытие…' : 'Закрытие брони' }}</span></button>
                                <button
                                    type="button"
                                    class="a-button a-button--stroke a-button--big admin-board__button admin-board__unissue"
                                    data-role-required="R2"
                                    v-if="can('booking_unissue')"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('unissue', item)"
                                ><span class="a-button__label">{{ operationId === item.id && operationAction === 'unissue' ? 'Отмена…' : 'Отмена выдачи' }}</span></button>
                            </div>
                        </article>
                        <p class="admin-board__empty enplus-state--muted" v-if="columnItems(column.status).length === 0">
                            Нет заявок
                        </p>
                    </section>
                </div>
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
        const source = root.querySelector('[data-admin-board-config]');
        const initialAccess = source
            ? JSON.parse(source.textContent)
            : {role: 'anonymous', userId: 0, permissions: {}};

        return new (resolveVueConstructor())({
            render: function (createElement) {
                return createElement(component, {
                    props: {initialAccess: initialAccess}
                });
            }
        }).$mount(root);
    }

    const api = {component: component, mount: mount, resolveVueConstructor: resolveVueConstructor};

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }

    global.EnplusAdminBoard = api;

    function initializeComponents() {
        const VueConstructor = resolveVueConstructor();
        if (!VueConstructor) {
            return;
        }
        VueConstructor.component('enplus-admin-board', component);
        if (global.BX && global.document) {
            global.BX.ready(function () {
                Array.prototype.forEach.call(global.document.querySelectorAll('[data-admin-board]'), function (root) {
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
