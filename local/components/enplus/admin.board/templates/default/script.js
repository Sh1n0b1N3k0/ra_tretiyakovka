(function (global) {
    'use strict';

    const MOSCOW_OFFSET_MS = 3 * 60 * 60 * 1000;
    const DAY_MS = 24 * 60 * 60 * 1000;

    const component = {
        name: 'EnplusAdminBoard',
        data: function () {
            return {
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
                returnToday: ''
            };
        },
        mounted: function () {
            this.loadBoard().catch(function () {});
            this.startSlaTimer();
            this.syncReturnToday();
            this.startReturnTodayTimer();
        },
        beforeDestroy: function () {
            this.stopSlaTimer();
            this.stopReturnTodayTimer();
        },
        methods: {
            loadBoard: function () {
                const serial = (this._requestSerial || 0) + 1;
                this._requestSerial = serial;
                this.loading = true;
                this.error = '';

                return global.BX.ajax.runAction('enplus:booking.adminList').then(function (response) {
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
                    issue: 'enplus:admin.issue',
                    close: 'enplus:admin.close',
                    cancel: 'enplus:booking.cancel',
                    unissue: 'enplus:admin.unissue',
                    unclose: 'enplus:admin.unclose'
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
            <div>
                <h2>Рабочее место администратора</h2>
                <p v-if="loading && !loaded">Загрузка заявок…</p>
                <p class="admin-board__error" role="alert" v-if="error">{{ error }}</p>
                <p class="admin-board__success" role="status" v-if="success">{{ success }}</p>
                <div class="admin-board__columns">
                    <section
                        v-for="column in columnsConfig"
                        :key="column.status"
                        class="board-col"
                        :data-status="column.status"
                    >
                        <header class="admin-board__column-header">
                            <h3>{{ column.title }}</h3>
                            <span>{{ columnItems(column.status).length }}</span>
                        </header>
                        <article
                            v-for="item in columnItems(column.status)"
                            :key="item.id"
                            class="board-card"
                            :class="{processing: operationId === item.id, 'sla-overdue': column.status === 'new' && isSlaOverdue(item), 'return-today': column.status === 'issued' && isReturnToday(item)}"
                            :data-booking-id="item.id"
                        >
                            <h4>{{ item.owner_name || 'Владелец #' + item.owner_id }}</h4>
                            <p
                                v-if="column.status === 'new' && isSlaOverdue(item)"
                                class="admin-board__sla"
                                role="note"
                                aria-label="Заявка ожидает обработки больше 24 часов"
                            >
                                <svg class="sla-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                                    <circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"></circle>
                                    <path d="M12 7v5l3 2" fill="none" stroke="currentColor" stroke-width="2"></path>
                                </svg>
                                <span>&gt;24 ч</span>
                            </p>
                            <p
                                v-if="column.status === 'issued' && isReturnToday(item)"
                                class="admin-board__return-today"
                                role="note"
                            >Возврат сегодня</p>
                            <p
                                v-if="column.status === 'issued' && isOverdue(item)"
                                class="overdue-badge"
                                role="note"
                                :aria-label="'Просрочена, дата возврата ' + formatDate(item.return_date)"
                            >Просрочена · {{ formatDate(item.return_date) }}</p>
                            <p v-if="item.owner_email" class="admin-board__muted">{{ item.owner_email }}</p>
                            <p>
                                {{ formatDate(item.date_from) }} — {{ formatDate(item.date_to) }}
                                · {{ item.card_qty }} карт
                            </p>
                            <p>Возврат: {{ formatDate(item.return_date) }}</p>
                            <p v-if="item.initiator_id !== item.owner_id" class="admin-board__muted">
                                Инициатор: {{ item.initiator_name || '#' + item.initiator_id }}
                            </p>
                            <p class="admin-board__muted">Создана: {{ formatDateTime(item.created_at) }}</p>
                            <p v-if="item.issued_at">Выдана: {{ formatDateTime(item.issued_at) }}</p>
                            <p v-if="item.returned_at">Возвращена: {{ formatDateTime(item.returned_at) }}</p>
                            <p v-if="column.status === 'done'">Статус: {{ statusTitle(item.status) }}</p>
                            <div class="admin-board__actions" v-if="column.status === 'done' && item.status === 'closed'">
                                <button
                                    type="button"
                                    class="admin-board__button admin-board__unclose"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('unclose', item)"
                                >{{ operationId === item.id && operationAction === 'unclose' ? 'Отмена…' : 'Отмена закрытия' }}</button>
                            </div>
                            <div class="admin-board__actions" v-if="column.status === 'new'">
                                <button
                                    type="button"
                                    class="admin-board__button admin-board__button--primary admin-board__issue"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('issue', item)"
                                >{{ operationId === item.id && operationAction === 'issue' ? 'Выдача…' : 'Выдать' }}</button>
                                <button
                                    type="button"
                                    class="admin-board__button admin-board__cancel"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('cancel', item)"
                                >Отменить</button>
                            </div>
                            <div class="admin-board__actions" v-if="column.status === 'issued'">
                                <button
                                    type="button"
                                    class="admin-board__button admin-board__button--primary admin-board__close"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('close', item)"
                                >{{ operationId === item.id && operationAction === 'close' ? 'Закрытие…' : 'Закрытие брони' }}</button>
                                <button
                                    type="button"
                                    class="admin-board__button admin-board__unissue"
                                    :disabled="loading || operationId !== null"
                                    @click="runOperation('unissue', item)"
                                >{{ operationId === item.id && operationAction === 'unissue' ? 'Отмена…' : 'Отмена выдачи' }}</button>
                            </div>
                        </article>
                        <p class="admin-board__empty" v-if="columnItems(column.status).length === 0">
                            Нет заявок
                        </p>
                    </section>
                </div>
            </div>
        `
    };

    function mount(root) {
        return new global.Vue({
            render: function (createElement) {
                return createElement(component);
            }
        }).$mount(root);
    }

    const api = {component: component, mount: mount};

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }

    global.EnplusAdminBoard = api;

    if (global.Vue) {
        global.Vue.component('enplus-admin-board', component);
    }

    if (global.BX && global.document) {
        global.BX.ready(function () {
            Array.prototype.forEach.call(global.document.querySelectorAll('[data-admin-board]'), mount);
        });
    }
})(typeof window !== 'undefined' ? window : globalThis);
