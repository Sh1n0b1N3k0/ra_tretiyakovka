(function (global) {
    'use strict';

    const component = {
        name: 'EnplusNsiStockTable',
        props: {
            initialItems: {
                type: Array,
                required: true
            },
            initialClosedDates: {
                type: Array,
                required: false,
                default: function () {
                    return [];
                }
            }
        },
        data: function () {
            return {
                items: this.initialItems.map(this.createItem),
                closedDates: (this.initialClosedDates || []).map(this.createClosedDate.bind(this)),
                newClosedDate: '',
                closedDateBusy: false,
                closedDateStatus: '',
                closedDateMessage: ''
            };
        },
        computed: {
            sortedClosedDates: function () {
                return this.closedDates.slice().sort(function (left, right) {
                    return left.date.localeCompare(right.date);
                });
            }
        },
        methods: {
            createItem: function (stock) {
                return {
                    date: stock.date,
                    displayDate: stock.display_date || stock.date,
                    savedTotal: Number(stock.total),
                    draftTotal: String(stock.total),
                    available: Number(stock.available),
                    reserved: Number(stock.reserved),
                    dirty: false,
                    saving: false,
                    status: '',
                    message: ''
                };
            },
            createClosedDate: function (closedDate) {
                return {
                    id: closedDate.id,
                    date: closedDate.date,
                    displayDate: closedDate.display_date || this.formatClosedDate(closedDate.date),
                    source: closedDate.source || 'manual',
                    note: closedDate.note || '',
                    deleting: false
                };
            },
            openClosedDateCalendar: function () {
                const input = this.$refs.closedDateInput;

                if (!input || typeof global.BX.calendar !== 'function') {
                    return;
                }

                global.BX.calendar({
                    node: input,
                    field: input,
                    bTime: false,
                    callback: function () {
                        this.newClosedDate = input.value;
                    }.bind(this)
                });
            },
            requestAddClosedDate: function () {
                const date = this.normalizeClosedDate(this.newClosedDate);

                if (date === null) {
                    this.closedDateStatus = 'error';
                    this.closedDateMessage = 'Выберите корректную дату';
                    return;
                }

                if (this.closedDates.some(function (item) { return item.date === date; })) {
                    this.closedDateStatus = 'error';
                    this.closedDateMessage = 'Эта дата уже закрыта';
                    return;
                }

                return this.confirmAction(
                    'Добавить ' + this.formatClosedDate(date) + ' в закрытые даты?',
                    function () {
                        return this.saveClosedDate(date);
                    }.bind(this)
                );
            },
            saveClosedDate: function (date) {
                if (this.closedDateBusy) {
                    return;
                }

                this.closedDateBusy = true;
                this.closedDateStatus = 'saving';
                this.closedDateMessage = '';

                return global.BX.ajax.runAction('enplus:nsi.closeddate.add', {
                    data: {date: date}
                }).then(function (response) {
                    const exists = this.closedDates.some(function (item) {
                        return item.date === response.data.date;
                    });

                    if (!exists) {
                        this.closedDates.push(this.createClosedDate(response.data));
                    }

                    this.newClosedDate = '';
                    this.closedDateBusy = false;
                    this.closedDateStatus = 'saved';
                    this.closedDateMessage = 'Закрытая дата добавлена';
                    this.clearAvailabilityCache();
                }.bind(this)).catch(function (error) {
                    this.closedDateBusy = false;
                    this.closedDateStatus = 'error';
                    this.closedDateMessage = this.errorMessage(error);
                }.bind(this));
            },
            requestDeleteClosedDate: function (item) {
                if (item.deleting) {
                    return;
                }

                return this.confirmAction(
                    'Удалить закрытую дату ' + item.displayDate + '?',
                    function () {
                        return this.deleteClosedDate(item);
                    }.bind(this)
                );
            },
            deleteClosedDate: function (item) {
                if (this.closedDateBusy) {
                    return;
                }

                item.deleting = true;
                this.closedDateBusy = true;
                this.closedDateStatus = 'saving';
                this.closedDateMessage = '';

                return global.BX.ajax.runAction('enplus:nsi.closeddate.delete', {
                    data: {date: item.date}
                }).then(function () {
                    this.closedDates = this.closedDates.filter(function (closedDate) {
                        return closedDate.date !== item.date;
                    });
                    item.deleting = false;
                    this.closedDateBusy = false;
                    this.closedDateStatus = 'saved';
                    this.closedDateMessage = 'Закрытая дата удалена';
                    this.clearAvailabilityCache();
                }.bind(this)).catch(function (error) {
                    item.deleting = false;
                    this.closedDateBusy = false;
                    this.closedDateStatus = 'error';
                    this.closedDateMessage = this.errorMessage(error);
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
            normalizeClosedDate: function (value) {
                const normalized = String(value || '').trim();
                let iso = normalized;
                const russianDate = normalized.match(/^(\d{2})\.(\d{2})\.(\d{4})$/);

                if (russianDate) {
                    iso = russianDate[3] + '-' + russianDate[2] + '-' + russianDate[1];
                }

                if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) {
                    return null;
                }

                const parsed = new Date(iso + 'T00:00:00Z');

                return !Number.isNaN(parsed.getTime()) && parsed.toISOString().slice(0, 10) === iso
                    ? iso
                    : null;
            },
            formatClosedDate: function (date) {
                return date.slice(8, 10) + '.' + date.slice(5, 7) + '.' + date.slice(0, 4);
            },
            clearAvailabilityCache: function () {
                const storage = global.localStorage;

                if (!storage) {
                    return;
                }

                const keys = [];

                for (let index = 0; index < storage.length; index++) {
                    const key = storage.key(index);

                    if (key && key.indexOf('enplus.booking.') === 0
                        && /(availability|matrix|closed_?dates?)/i.test(key)
                    ) {
                        keys.push(key);
                    }
                }

                keys.forEach(function (key) {
                    storage.removeItem(key);
                });
            },
            closedDateStatusText: function () {
                if (this.closedDateStatus === 'saving') {
                    return 'Сохранение…';
                }

                return this.closedDateMessage;
            },
            onTotalInput: function (item, event) {
                const value = event.target.textContent.trim();
                item.draftTotal = value;
                item.dirty = value !== String(item.savedTotal);
                item.status = '';
                item.message = '';
            },
            onTotalBlur: function (item, event) {
                if (item.saving) {
                    return;
                }

                const total = this.readTotal(item.draftTotal);

                if (total === null) {
                    item.dirty = true;
                    item.status = 'error';
                    item.message = 'Введите целое неотрицательное число';
                    return;
                }

                if (!item.dirty && total === item.savedTotal) {
                    item.draftTotal = String(item.savedTotal);
                    event.target.textContent = item.draftTotal;
                    return;
                }

                return this.save(item, total, event.target);
            },
            onEnter: function (item, event) {
                event.target.blur();
            },
            onEscape: function (item, event) {
                item.draftTotal = String(item.savedTotal);
                item.dirty = false;
                item.status = '';
                item.message = '';
                event.target.textContent = item.draftTotal;
                event.target.blur();
            },
            readTotal: function (value) {
                const normalized = String(value).trim();

                if (!/^\d+$/.test(normalized)) {
                    return null;
                }

                const total = Number(normalized);

                return Number.isSafeInteger(total) ? total : null;
            },
            save: function (item, total, cell) {
                if (item.saving) {
                    return;
                }

                item.saving = true;
                item.dirty = true;
                item.status = 'saving';
                item.message = '';

                return global.BX.ajax.runAction('enplus:nsi.stock.update', {
                    data: {
                        date: item.date,
                        total: total
                    }
                }).then(function (response) {
                    const stock = response.data;
                    item.savedTotal = Number(stock.total);
                    item.draftTotal = String(stock.total);
                    item.available = Number(stock.available);
                    item.reserved = Number(stock.reserved);
                    item.dirty = false;
                    item.saving = false;
                    item.status = 'saved';
                    item.message = '';
                    cell.textContent = item.draftTotal;
                }).catch(function (error) {
                    item.saving = false;
                    item.dirty = true;
                    item.status = 'error';
                    item.message = component.methods.errorMessage(error);
                });
            },
            errorMessage: function (error) {
                if (error && error.errors && error.errors[0] && error.errors[0].message) {
                    return error.errors[0].message;
                }

                return error && error.message ? error.message : 'Ошибка сохранения';
            },
            statusText: function (item) {
                if (item.saving) {
                    return 'Не сохранено · Сохранение…';
                }

                if (item.status === 'error') {
                    return 'Не сохранено · ' + item.message;
                }

                if (item.dirty) {
                    return 'Не сохранено';
                }

                return item.status === 'saved' ? 'Сохранено' : '';
            }
        },
        template: `
            <div>
                <table class="nsi-panel__table" v-if="items.length">
                    <thead>
                    <tr>
                        <th scope="col">Дата</th>
                        <th scope="col">Всего</th>
                        <th scope="col">Доступно</th>
                        <th scope="col">Зарезервировано</th>
                        <th scope="col">Состояние</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr
                        v-for="item in items"
                        :key="item.date"
                        class="nsi-panel__row"
                        :class="{changed: item.dirty, saving: item.saving}"
                        :data-date="item.date"
                    >
                        <td>{{ item.displayDate }}</td>
                        <td class="nsi-panel__total">
                            <span
                                class="nsi-panel__editor"
                                role="spinbutton"
                                inputmode="numeric"
                                :aria-label="'Всего карт на ' + item.displayDate"
                                :aria-invalid="item.status === 'error' ? 'true' : 'false'"
                                :aria-valuenow="item.draftTotal"
                                :contenteditable="item.saving ? 'false' : 'true'"
                                @input="onTotalInput(item, $event)"
                                @blur="onTotalBlur(item, $event)"
                                @keydown.enter.prevent="onEnter(item, $event)"
                                @keydown.esc.prevent="onEscape(item, $event)"
                            >{{ item.draftTotal }}</span>
                        </td>
                        <td class="nsi-panel__available">{{ item.available }}</td>
                        <td class="nsi-panel__reserved">{{ item.reserved }}</td>
                        <td>
                            <span
                                class="nsi-panel__status"
                                role="status"
                                aria-live="polite"
                                :data-state="item.status"
                            >{{ statusText(item) }}</span>
                        </td>
                    </tr>
                    </tbody>
                </table>
                <p class="nsi-panel__empty" v-else>Нет данных об остатках.</p>

                <section class="nsi-panel__closed-dates" aria-labelledby="nsi-closed-dates-title">
                    <h3 id="nsi-closed-dates-title">Закрытые даты</h3>
                    <div class="nsi-panel__closed-date-form">
                        <input
                            ref="closedDateInput"
                            class="nsi-panel__date-input"
                            type="text"
                            inputmode="numeric"
                            autocomplete="off"
                            placeholder="ДД.ММ.ГГГГ"
                            aria-label="Новая закрытая дата"
                            v-model="newClosedDate"
                            @focus="openClosedDateCalendar"
                        >
                        <button type="button" class="nsi-panel__button" @click="openClosedDateCalendar">
                            Календарь
                        </button>
                        <button
                            type="button"
                            class="nsi-panel__button nsi-panel__button--primary"
                            :disabled="closedDateBusy"
                            @click="requestAddClosedDate"
                        >+ Добавить дату</button>
                    </div>
                    <p
                        class="nsi-panel__closed-date-status"
                        role="status"
                        aria-live="polite"
                        :data-state="closedDateStatus"
                    >{{ closedDateStatusText() }}</p>
                    <ul class="nsi-panel__closed-date-list" v-if="sortedClosedDates.length">
                        <li
                            v-for="item in sortedClosedDates"
                            :key="item.date"
                            class="nsi-panel__closed-date-item"
                            :data-date="item.date"
                        >
                            <time :datetime="item.date">{{ item.displayDate }}</time>
                            <button
                                type="button"
                                class="nsi-panel__button nsi-panel__button--danger"
                                :disabled="item.deleting || closedDateBusy"
                                @click="requestDeleteClosedDate(item)"
                            >{{ item.deleting ? 'Удаление…' : 'Удалить' }}</button>
                        </li>
                    </ul>
                    <p class="nsi-panel__empty" v-else>Нет закрытых дат.</p>
                </section>
            </div>
        `
    };

    function mount(root) {
        const source = root.querySelector('[data-nsi-panel-items]');
        const closedDatesSource = root.querySelector('[data-nsi-panel-closed-dates]');
        const initialItems = JSON.parse(source.textContent);
        const initialClosedDates = closedDatesSource ? JSON.parse(closedDatesSource.textContent) : [];

        return new global.Vue({
            render: function (createElement) {
                return createElement(component, {
                    props: {
                        initialItems: initialItems,
                        initialClosedDates: initialClosedDates
                    }
                });
            }
        }).$mount(root);
    }

    const api = {
        component: component,
        mount: mount
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }

    global.EnplusNsiPanel = api;

    if (global.Vue) {
        global.Vue.component('enplus-nsi-stock-table', component);
    }

    if (global.BX && global.document) {
        global.BX.ready(function () {
            Array.prototype.forEach.call(global.document.querySelectorAll('[data-nsi-panel]'), mount);
        });
    }
})(typeof window !== 'undefined' ? window : globalThis);
