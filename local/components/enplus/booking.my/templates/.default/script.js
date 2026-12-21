(function (global) {
    'use strict';

    const component = {
        name: 'EnplusBookingMy',
        props: {
            initialItems: {type: Array, required: true}
        },
        data: function () {
            return {
                items: this.initialItems.map((item) => ({...item})),
                confirmingId: null,
                cancellingId: null,
                error: ''
            };
        },
        methods: {
            formatDate: function (value) {
                const parts = String(value).split('-');
                return parts.length === 3 ? parts[2] + '.' + parts[1] + '.' + parts[0] : value;
            },
            statusClass: function (item) {
                return item.is_overdue ? 'overdue' : item.status;
            },
            statusText: function (item) {
                return item.is_overdue ? 'Просрочено' : item.status_title;
            },
            requestCancel: function (item) {
                if (item.status !== 'new' || !item.can_cancel || this.cancellingId !== null) {
                    return;
                }
                this.confirmingId = item.id;
                this.error = '';
            },
            dismissCancel: function () {
                if (this.cancellingId === null) {
                    this.confirmingId = null;
                }
            },
            confirmCancel: function (item) {
                if (this.cancellingId !== null || item.id !== this.confirmingId || item.status !== 'new') {
                    return;
                }
                this.cancellingId = item.id;
                this.error = '';

                return global.BX.ajax.runAction('enplus:booking.BookingController.cancel', {data: {id: item.id}})
                    .then(() => {
                        this.items = this.items.filter((candidate) => candidate.id !== item.id);
                        this.confirmingId = null;
                    })
                    .catch((error) => {
                        this.error = error && error.errors && error.errors[0]
                            ? error.errors[0].message
                            : (error.message || 'Не удалось отменить бронь');
                    })
                    .finally(() => {
                        this.cancellingId = null;
                    });
            }
        },
        template: `
            <section class="booking-my enplus-ui" aria-label="Мои активные брони">
                <h2 class="h3">Мои активные брони</h2>
                <div class="a-card a-card--main-page booking-my__empty" v-if="items.length === 0" data-booking-my-empty role="status">
                    <strong>Нет активных броней</strong>
                    <span>Выберите даты и количество карт в форме ниже, чтобы создать бронь.</span>
                </div>
                <article v-for="item in items" :key="item.id" class="a-card a-card--main-page booking-my__card" :data-booking-id="item.id">
                    <div class="booking-my__head">
                        <strong>Бронь №{{ item.id }}</strong>
                        <span class="a-tag a-tag--mini enplus-pill booking-my__status" :class="['enplus-status--' + statusClass(item), statusClass(item)]">
                            <span class="a-tag__label">{{ statusText(item) }}</span>
                        </span>
                    </div>
                    <p>{{ formatDate(item.date_from) }} — {{ formatDate(item.date_to) }} · Карт: {{ item.card_qty }}</p>
                    <p>Вернуть до {{ formatDate(item.return_date) }}</p>
                    <button v-if="item.status === 'new' && item.can_cancel" type="button" class="a-button a-button--stroke-accent a-button--big booking-my__cancel"
                        :disabled="cancellingId !== null" @click="requestCancel(item)" data-booking-cancel><span class="a-button__label">Отменить</span></button>
                    <div v-if="confirmingId === item.id" class="a-card booking-my__confirm" role="alertdialog" aria-label="Подтверждение отмены">
                        <p>Отменить бронь №{{ item.id }}?</p>
                        <button type="button" class="a-button a-button--accent a-button--big booking-my__cancel" :disabled="cancellingId !== null"
                            @click="confirmCancel(item)" data-booking-cancel-confirm><span class="a-button__label">{{ cancellingId === item.id ? 'Отмена…' : 'Подтвердить отмену' }}</span></button>
                        <button type="button" class="a-button a-button--stroke a-button--big" :disabled="cancellingId !== null" @click="dismissCancel"><span class="a-button__label">Не отменять</span></button>
                    </div>
                </article>
                <p v-if="error" class="booking-my__error enplus-state--error" role="alert" data-booking-my-error>{{ error }}</p>
            </section>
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
        const source = root.querySelector('[data-booking-my-items]');
        const initialItems = JSON.parse(source.textContent);
        return new (resolveVueConstructor())({
            render: function (createElement) {
                return createElement(component, {props: {initialItems: initialItems}});
            }
        }).$mount(root);
    }

    const api = {component: component, mount: mount, resolveVueConstructor: resolveVueConstructor};
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }
    global.EnplusBookingMy = api;
    function initializeComponents() {
        const VueConstructor = resolveVueConstructor();
        if (!VueConstructor) {
            return;
        }
        VueConstructor.component('enplus-booking-my', component);
        if (global.BX && global.document) {
            global.BX.ready(function () {
                Array.prototype.forEach.call(global.document.querySelectorAll('[data-booking-my]'), function (root) {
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
