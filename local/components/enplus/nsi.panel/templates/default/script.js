(function (global) {
    'use strict';

    const component = {
        name: 'EnplusNsiStockTable',
        props: {
            initialItems: {
                type: Array,
                required: true
            }
        },
        data: function () {
            return {
                items: this.initialItems.map(this.createItem)
            };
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
            </div>
        `
    };

    function mount(root) {
        const source = root.querySelector('[data-nsi-panel-items]');
        const initialItems = JSON.parse(source.textContent);

        return new global.Vue({
            render: function (createElement) {
                return createElement(component, {
                    props: {
                        initialItems: initialItems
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
