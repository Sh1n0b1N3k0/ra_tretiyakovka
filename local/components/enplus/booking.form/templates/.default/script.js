(function (global) {
    'use strict';

    const DEFAULT_DEBOUNCE_DELAY = 300;

    const component = {
        name: 'EnplusBookingMatrix',
        props: {
            initialConfig: {
                type: Object,
                required: true
            }
        },
        data: function () {
            const editBooking = this.initialConfig.editBooking || null;

            return {
                editBooking: editBooking,
                dates: this.initialConfig.dates.map((entry) => this.createDate(entry)),
                qty: Number(editBooking ? editBooking.cardQty : this.initialConfig.qty),
                draftQty: String(editBooking ? editBooking.cardQty : this.initialConfig.qty),
                maxQuantity: Number(this.initialConfig.maxQuantity),
                returnDatePreview: this.initialConfig.returnDatePreview || '',
                debounceDelay: Number(this.initialConfig.debounceDelay || DEFAULT_DEBOUNCE_DELAY),
                dateFrom: editBooking ? editBooking.dateFrom : '',
                dateTo: editBooking ? editBooking.dateTo : '',
                previewRange: null,
                drag: null,
                suppressClick: false,
                touchStart: null,
                suppressTouchClick: false,
                touchClickTimer: null,
                debounceTimer: null,
                requestId: 0,
                loading: false,
                validationError: '',
                requestError: '',
                selectionError: '',
                saving: false,
                updateError: '',
                updateSuccess: '',
                formTimeout: Number(this.initialConfig.formTimeout || 0),
                formKey: String(this.initialConfig.formKey || 'booking-create'),
                userId: Number(this.initialConfig.userId || 0),
                hasActiveBooking: Boolean(this.initialConfig.hasActiveBooking),
                maxDate: this.initialConfig.maxDate || '',
                remainingSeconds: Number(this.initialConfig.formTimeout || 0),
                countdownTimer: null,
                formStartedAt: 0,
                expired: false,
                createSuccess: '',
                deadlineRequestId: 0
            };
        },
        methods: {
            createDate: function (entry) {
                const parts = String(entry.date).split('-');
                let status = entry.status || 'insufficient';
                let available = Number(entry.available);
                const edit = this.editBooking || this.initialConfig.editBooking;
                const baseStatus = status === 'closed' || status === 'blocked_v01' ? status : null;
                if (edit && baseStatus === null && edit.reservedDates.indexOf(entry.date) !== -1) {
                    available += Number(edit.cardQty);
                    status = available >= Number(edit.cardQty) ? 'available' : 'insufficient';
                }

                return {
                    date: entry.date,
                    available: available,
                    weekday: entry.weekday || '',
                    displayDate: entry.display_date || parts[2] + '.' + parts[1] + '.' + parts[0],
                    status: status,
                    baseStatus: baseStatus,
                    reason: entry.reason || ''
                };
            },
            readQuantity: function (value) {
                const normalized = String(value).trim();
                if (!/^\d+$/.test(normalized)) {
                    return null;
                }

                const quantity = Number(normalized);
                if (!Number.isSafeInteger(quantity) || quantity < 1 || quantity > this.maxQuantity) {
                    return null;
                }

                return quantity;
            },
            onQtyInput: function (event) {
                this.touchDraft();
                this.draftQty = event.target.value;
                this.requestId++;
                clearTimeout(this.debounceTimer);
                this.requestError = '';

                const quantity = this.readQuantity(this.draftQty);
                if (quantity === null) {
                    this.loading = false;
                    this.validationError = 'Введите целое число от 1 до ' + this.maxQuantity;
                    return;
                }

                this.validationError = '';
                this.qty = quantity;
                this.recalculateLocal();
                this.ensureSelectionAvailable();

                const requestId = this.requestId;
                this.debounceTimer = setTimeout(() => {
                    this.loadAvailability(quantity, requestId);
                }, this.debounceDelay);
            },
            recalculateLocal: function () {
                this.dates.forEach((date) => {
                    if (date.baseStatus !== null) {
                        date.status = date.baseStatus;
                        return;
                    }

                    date.status = date.available >= this.qty ? 'available' : 'insufficient';
                    date.reason = date.status === 'insufficient' ? 'V03' : '';
                });
            },
            loadAvailability: function (quantity, requestId) {
                this.loading = true;

                return global.BX.ajax.runAction('enplus:booking.AvailabilityController.get', {
                    data: {
                        qty: quantity
                    }
                }).then((response) => {
                    if (requestId !== this.requestId) {
                        return;
                    }

                    this.dates = response.data.dates.map((entry) => this.createDate(entry));
                    if (!this.dateTo) {
                        this.returnDatePreview = response.data.return_date_preview || '';
                    }
                    this.loading = false;
                    this.requestError = '';
                    this.ensureSelectionAvailable();
                }).catch((error) => {
                    if (requestId !== this.requestId) {
                        return;
                    }

                    this.loading = false;
                    this.requestError = this.errorMessage(error);
                });
            },
            errorMessage: function (error) {
                if (error && error.errors && error.errors[0] && error.errors[0].message) {
                    return error.errors[0].message;
                }

                return error && error.message ? error.message : 'Не удалось обновить доступность';
            },
            isSelectable: function (date) {
                return date.status === 'available';
            },
            rangeBetween: function (start, end) {
                const from = start < end ? start : end;
                const to = start < end ? end : start;

                return this.dates.filter(function (date) {
                    return date.date >= from && date.date <= to;
                });
            },
            isRangeAvailable: function (start, end) {
                const range = this.rangeBetween(start, end);
                if (range.length === 0 || !this.isSelectable(range[0]) || !this.isSelectable(range[range.length - 1])) {
                    return false;
                }

                return range.every(function (date) {
                    return date.status === 'available' || date.status === 'closed';
                });
            },
            closedDatesInRange: function () {
                if (!this.dateFrom || !this.dateTo) {
                    return [];
                }

                return this.rangeBetween(this.dateFrom, this.dateTo).filter(function (date) {
                    return date.status === 'closed';
                });
            },
            commitRange: function (start, end) {
                if (!this.isRangeAvailable(start, end)) {
                    this.selectionError = 'В диапазоне есть недоступные даты';
                    return false;
                }

                this.dateFrom = start < end ? start : end;
                this.dateTo = start < end ? end : start;
                this.selectionError = '';
                this.touchDraft();
                this.loadReturnDate();

                return true;
            },
            onCellClick: function (date) {
                if (this.suppressClick) {
                    this.suppressClick = false;
                    return;
                }
                if (this.suppressTouchClick) {
                    this.suppressTouchClick = false;
                    clearTimeout(this.touchClickTimer);
                    return;
                }

                this.selectCell(date);
            },
            selectCell: function (date) {
                if (!this.isSelectable(date)) {
                    this.selectionError = 'Эта дата недоступна для выбора';
                    return;
                }

                if (!this.dateFrom || this.dateTo) {
                    this.touchDraft();
                    this.dateFrom = date.date;
                    this.dateTo = '';
                    this.selectionError = '';
                    return;
                }

                this.commitRange(this.dateFrom, date.date);
            },
            startTouch: function (date, event) {
                if (!this.isSelectable(date) || !event.touches || event.touches.length !== 1) {
                    this.touchStart = null;
                    return;
                }

                this.drag = null;
                this.previewRange = null;
                this.touchStart = {
                    date: date.date,
                    moved: false
                };
            },
            moveTouch: function () {
                if (this.touchStart) {
                    this.touchStart.moved = true;
                }
            },
            finishTouch: function (date, event) {
                const touch = this.touchStart;
                this.touchStart = null;
                if (!touch || touch.date !== date.date) {
                    return;
                }

                if (!touch.moved && this.isSelectable(date)) {
                    if (event && event.cancelable) {
                        event.preventDefault();
                    }
                    this.selectCell(date);
                }

                this.suppressTouchClick = true;
                clearTimeout(this.touchClickTimer);
                this.touchClickTimer = setTimeout(() => {
                    this.suppressTouchClick = false;
                }, 400);
            },
            cancelTouch: function () {
                this.touchStart = null;
            },
            startDrag: function (date, event) {
                if (!this.isSelectable(date)) {
                    return;
                }
                if (event) {
                    event.preventDefault();
                }

                this.drag = {
                    anchor: date.date,
                    current: date.date,
                    moved: false
                };
                this.previewRange = [date.date, date.date];
                this.selectionError = '';
            },
            enterDrag: function (date) {
                if (!this.drag || date.date === this.drag.current) {
                    return;
                }

                this.drag.current = date.date;
                this.drag.moved = true;
                this.previewRange = this.isRangeAvailable(this.drag.anchor, date.date)
                    ? [this.drag.anchor, date.date]
                    : null;
            },
            finishDrag: function (date) {
                if (!this.drag) {
                    return;
                }
                if (date && date.date !== this.drag.current) {
                    this.enterDrag(date);
                }

                const drag = this.drag;
                this.drag = null;
                this.previewRange = null;

                if (drag.moved) {
                    this.commitRange(drag.anchor, drag.current);
                    this.suppressClick = true;
                    setTimeout(() => {
                        this.suppressClick = false;
                    }, 0);
                }
            },
            ensureSelectionAvailable: function () {
                if (!this.dateFrom) {
                    return;
                }

                const end = this.dateTo || this.dateFrom;
                if (!this.isRangeAvailable(this.dateFrom, end)) {
                    this.dateFrom = '';
                    this.dateTo = '';
                    this.selectionError = 'Выбор сброшен: доступность изменилась';
                }
            },
            isSelected: function (date) {
                if (!this.dateFrom) {
                    return false;
                }
                if (!this.dateTo) {
                    return date.date === this.dateFrom;
                }

                const range = this.rangeBetween(this.dateFrom, this.dateTo);

                return range.some(function (item) {
                    return item.date === date.date;
                });
            },
            isPreviewed: function (date) {
                if (!this.previewRange) {
                    return false;
                }

                return this.rangeBetween(this.previewRange[0], this.previewRange[1]).some(function (item) {
                    return item.date === date.date;
                });
            },
            cellClass: function (date) {
                const classes = {
                    'a-card': true,
                    'a-card--main-page': true,
                    'booking-form__cell': true,
                    selected: this.isSelected(date),
                    selecting: this.isPreviewed(date),
                    'enplus-state--selected': this.isSelected(date) || this.isPreviewed(date),
                    'enplus-state--muted': date.status === 'closed' || date.status === 'blocked_v01',
                    'enplus-state--warning': date.status === 'insufficient'
                };
                classes[date.status] = true;

                return classes;
            },
            availabilityText: function (date) {
                if (date.status === 'closed') {
                    return 'Закрыто · 0';
                }
                if (date.status === 'blocked_v01') {
                    return 'Недоступно · ' + date.available;
                }

                return 'Доступно: ' + date.available;
            },
            loadReturnDate: function () {
                if (!this.dateFrom || !this.dateTo) {
                    return Promise.resolve();
                }
                const requestId = ++this.deadlineRequestId;

                return global.BX.ajax.runAction('enplus:booking.BookingController.calcDeadline', {
                    data: {date_from: this.dateFrom, date_to: this.dateTo}
                }).then((response) => {
                    if (requestId === this.deadlineRequestId) {
                        this.returnDatePreview = response.data.return_date;
                    }
                }).catch((error) => {
                    if (requestId === this.deadlineRequestId) {
                        this.requestError = this.errorMessage(error);
                    }
                });
            },
            submitDisabled: function () {
                return this.expired
                    || this.saving
                    || this.readQuantity(this.draftQty) === null
                    || !this.dateFrom
                    || !this.dateTo
                    || (this.maxDate && this.dateTo > this.maxDate)
                    || (!this.editBooking && this.hasActiveBooking)
                    || !this.isRangeAvailable(this.dateFrom, this.dateTo);
            },
            submitBooking: function () {
                if (this.editBooking || this.submitDisabled()) {
                    return;
                }
                this.saving = true;

                return global.BX.ajax.runAction('enplus:booking.BookingController.create', {
                    data: {date_from: this.dateFrom, date_to: this.dateTo, card_qty: this.qty}
                }).then((response) => {
                    this.saving = false;
                    this.createSuccess = 'Бронь №' + response.data.bookingId + ' создана';
                    this.hasActiveBooking = true;
                    this.clearDraftTimestamp();
                }).catch((error) => {
                    this.saving = false;
                    this.requestError = this.errorMessage(error);
                });
            },
            storageKey: function () {
                return 'enplus.booking.form.' + this.userId + '.' + this.formKey;
            },
            touchDraft: function () {
                if (this.formTimeout < 1 || !global.localStorage || this.expired) {
                    return;
                }
                const now = Date.now();
                if (!this.formStartedAt) {
                    this.formStartedAt = now;
                }
                try {
                    global.localStorage.setItem(this.storageKey(), String(this.formStartedAt));
                } catch (error) {
                    return;
                }
            },
            clearDraftTimestamp: function () {
                if (this.formTimeout < 1) {
                    return;
                }
                if (global.localStorage) {
                    try {
                        global.localStorage.removeItem(this.storageKey());
                    } catch (error) {
                        return;
                    }
                }
            },
            startCountdown: function () {
                if (this.formTimeout < 1 || !global.localStorage) {
                    return;
                }
                const now = Date.now();
                let started = 0;
                try {
                    started = Number(global.localStorage.getItem(this.storageKey()));
                } catch (error) {
                    started = 0;
                }
                this.formStartedAt = started > 0 ? started : now;
                this.touchDraft();
                this.updateCountdown();
                if (!this.expired) {
                    this.countdownTimer = setInterval(() => this.updateCountdown(), 1000);
                }
            },
            updateCountdown: function () {
                const elapsed = Math.floor((Date.now() - this.formStartedAt) / 1000);
                this.remainingSeconds = Math.max(0, this.formTimeout - elapsed);
                if (this.remainingSeconds === 0 && !this.expired) {
                    this.expireForm();
                }
            },
            countdownText: function () {
                const minutes = Math.floor(this.remainingSeconds / 60);
                const seconds = this.remainingSeconds % 60;

                return String(minutes).padStart(2, '0') + ':' + String(seconds).padStart(2, '0');
            },
            expireForm: function () {
                if (this.expired) {
                    return Promise.resolve();
                }
                this.expired = true;
                clearInterval(this.countdownTimer);

                return global.BX.ajax.runAction('enplus:booking.BookingController.reset', {
                    data: {form_key: this.formKey}
                }).catch(() => null).then(() => {
                    this.dateFrom = '';
                    this.dateTo = '';
                    this.draftQty = '1';
                    this.qty = 1;
                    this.returnDatePreview = '';
                    this.clearDraftTimestamp();
                });
            },
            saveUpdate: function () {
                if (!this.editBooking || this.saving || this.submitDisabled()) {
                    return;
                }
                if (!this.dateFrom || !this.dateTo || this.readQuantity(this.draftQty) === null) {
                    this.updateError = 'Выберите доступный диапазон и укажите количество';
                    return;
                }

                this.saving = true;
                this.updateError = '';
                this.updateSuccess = '';

                return global.BX.ajax.runAction('enplus:booking.BookingController.update', {
                    data: {
                        id: this.editBooking.id,
                        date_from: this.dateFrom,
                        date_to: this.dateTo,
                        card_qty: this.qty
                    }
                }).then((response) => {
                    const updated = response.data;
                    this.editBooking = {
                        id: updated.bookingId,
                        dateFrom: updated.dateFrom,
                        dateTo: updated.dateTo,
                        cardQty: updated.cardQty,
                        returnDate: updated.returnDate,
                        reservedDates: updated.reservedDates,
                        userId: this.editBooking.userId,
                        ownerId: this.editBooking.ownerId
                    };
                    this.initialConfig.editBooking = this.editBooking;
                    this.returnDatePreview = updated.returnDate;
                    this.saving = false;
                    this.updateSuccess = 'Изменения сохранены';
                    this.clearDraftTimestamp();
                }).catch((error) => {
                    this.saving = false;
                    this.updateError = this.errorMessage(error);
                });
            },
            statusText: function () {
                if (this.updateError) {
                    return this.updateError;
                }
                if (this.validationError) {
                    return this.validationError;
                }
                if (this.requestError) {
                    return this.requestError;
                }
                if (this.selectionError) {
                    return this.selectionError;
                }

                return this.loading ? 'Обновление доступности…' : '';
            }
        },
        mounted: function () {
            this.boundMouseup = () => this.finishDrag();
            this.boundTouchend = () => this.cancelTouch();
            this.boundTouchcancel = () => this.cancelTouch();
            this.boundTouchmove = () => this.moveTouch();
            global.document.addEventListener('mouseup', this.boundMouseup);
            global.document.addEventListener('touchend', this.boundTouchend, {passive: true});
            global.document.addEventListener('touchcancel', this.boundTouchcancel, {passive: true});
            global.document.addEventListener('touchmove', this.boundTouchmove, {passive: true});
            this.startCountdown();
        },
        beforeDestroy: function () {
            clearTimeout(this.debounceTimer);
            clearTimeout(this.touchClickTimer);
            clearInterval(this.countdownTimer);
            this.touchStart = null;
            global.document.removeEventListener('mouseup', this.boundMouseup);
            global.document.removeEventListener('touchend', this.boundTouchend);
            global.document.removeEventListener('touchcancel', this.boundTouchcancel);
            global.document.removeEventListener('touchmove', this.boundTouchmove);
        },
        template: `
            <form class="booking-form enplus-ui" @submit.prevent>
                <div class="a-tag a-tag--stroke-accent booking-form__countdown" v-if="formTimeout > 0" data-booking-countdown>
                    <span class="a-tag__label">До сброса формы: <strong>{{ countdownText() }}</strong></span>
                </div>
                <div class="booking-form__fields">
                    <div class="a-control a-control--default booking-form__control" :class="{'a-control--error': validationError}">
                        <span class="a-control__label">Количество карт</span>
                        <label class="a-control__inner-wrapper">
                            <input
                                class="a-input a-input__target booking-form__quantity"
                                type="number"
                                inputmode="numeric"
                                name="card_qty"
                                min="1"
                                :max="maxQuantity"
                                :value="draftQty"
                                :aria-invalid="validationError ? 'true' : 'false'"
                                data-booking-qty
                                @input="onQtyInput"
                            >
                        </label>
                        <span class="a-control__error" v-if="validationError">{{ validationError }}</span>
                    </div>
                    <div class="a-control a-control--default booking-form__control">
                        <span class="a-control__label">Дата начала</span>
                        <label class="a-control__inner-wrapper">
                            <input class="a-input a-input__target booking-form__date-field" type="text" name="date_from" :value="dateFrom" readonly>
                        </label>
                    </div>
                    <div class="a-control a-control--default booking-form__control">
                        <span class="a-control__label">Дата окончания</span>
                        <label class="a-control__inner-wrapper">
                            <input class="a-input a-input__target booking-form__date-field" type="text" name="date_to" :value="dateTo" readonly>
                        </label>
                    </div>
                </div>
                <section class="a-card a-card--main-page booking-form__comparison" v-if="editBooking" data-booking-old-new aria-label="Подтверждение изменений">
                    <h3 class="h5">Проверьте изменения</h3>
                    <table>
                        <thead><tr><th scope="col">Параметр</th><th scope="col">Было</th><th scope="col">Станет</th></tr></thead>
                        <tbody>
                            <tr><th scope="row">Начало</th><td data-old-from>{{ editBooking.dateFrom }}</td><td data-new-from>{{ dateFrom }}</td></tr>
                            <tr><th scope="row">Окончание</th><td data-old-to>{{ editBooking.dateTo }}</td><td data-new-to>{{ dateTo }}</td></tr>
                            <tr><th scope="row">Количество</th><td data-old-qty>{{ editBooking.cardQty }}</td><td data-new-qty>{{ qty }}</td></tr>
                            <tr><th scope="row">Возврат</th><td>{{ editBooking.returnDate }}</td><td>{{ returnDatePreview }}</td></tr>
                        </tbody>
                    </table>
                    <button class="a-button a-button--accent a-button--big booking-form__save" type="button" :disabled="saving" @click="saveUpdate" data-booking-save>
                        <span class="a-button__label">{{ saving ? 'Сохранение…' : 'Сохранить изменения' }}</span>
                    </button>
                    <p class="enplus-state--success" role="status" data-booking-update-success>{{ updateSuccess }}</p>
                </section>
                <p class="booking-form__hint enplus-state--muted">Выберите начало и конец двумя кликами или тапами. На компьютере можно протянуть указатель по датам.</p>
                <div class="booking-form__legend" aria-label="Легенда">
                    <span class="a-tag a-tag--mini enplus-status--success"><i class="available"></i><span class="a-tag__label">Доступно</span></span>
                    <span class="a-tag a-tag--mini enplus-status--warning"><i class="insufficient"></i><span class="a-tag__label">Недостаточно карт</span></span>
                    <span class="a-tag a-tag--mini enplus-status--muted"><i class="closed"></i><span class="a-tag__label">Закрыто</span></span>
                    <span class="a-tag a-tag--mini enplus-status--selected"><i class="selected"></i><span class="a-tag__label">Выбрано</span></span>
                </div>
                <div class="booking-form__matrix" role="group" aria-label="Доступность карт по датам">
                    <button
                        v-for="date in dates"
                        :key="date.date"
                        type="button"
                        :class="cellClass(date)"
                        :data-date="date.date"
                        :disabled="!isSelectable(date)"
                        :aria-pressed="isSelected(date) ? 'true' : 'false'"
                        :aria-label="date.displayDate + ', ' + availabilityText(date)"
                        @click="onCellClick(date)"
                        @mousedown="startDrag(date, $event)"
                        @mouseover="enterDrag(date)"
                        @mouseup="finishDrag(date)"
                        @touchstart="startTouch(date, $event)"
                        @touchmove="moveTouch"
                        @touchend="finishTouch(date, $event)"
                        @touchcancel="cancelTouch"
                    >
                        <span class="booking-form__date">{{ date.displayDate }}</span>
                        <span class="booking-form__weekday">{{ date.weekday }}</span>
                        <span class="booking-form__available">{{ availabilityText(date) }}</span>
                    </button>
                </div>
                <p class="booking-form__warning enplus-state--warning" v-if="closedDatesInRange().length" data-booking-v04 role="alert">
                    Внимание: в выбранном диапазоне есть закрытые даты. Это не блокирует продолжение.
                </p>
                <p class="booking-form__status enplus-state--muted" role="status" aria-live="polite" data-booking-status>{{ statusText() }}</p>
                <button class="a-button a-button--accent a-button--big booking-form__save" v-if="!editBooking" type="button" :disabled="submitDisabled()" @click="submitBooking" data-booking-create>
                    <span class="a-button__label">{{ saving ? 'Создание…' : 'Забронировать' }}</span>
                </button>
                <p class="booking-form__warning booking-form__active-booking enplus-state--warning" v-if="!editBooking && hasActiveBooking" data-booking-active><strong>Создание брони недоступно</strong>У вас уже есть активная бронь.</p>
                <p class="enplus-state--success" role="status" data-booking-create-success>{{ createSuccess }}</p>
                <p class="booking-form__return enplus-state--muted" v-if="returnDatePreview">Предварительная дата возврата: {{ returnDatePreview }}</p>
            </form>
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
        const source = root.querySelector('[data-booking-form-config]');
        const initialConfig = JSON.parse(source.textContent);
        const vm = new (resolveVueConstructor())({
            render: function (createElement) {
                return createElement(component, {
                    props: {
                        initialConfig: initialConfig
                    }
                });
            }
        }).$mount(root);

        root.__enplusBookingForm = vm;

        return vm;
    }

    const api = {
        component: component,
        mount: mount,
        resolveVueConstructor: resolveVueConstructor,
        DEFAULT_DEBOUNCE_DELAY: DEFAULT_DEBOUNCE_DELAY
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }

    global.EnplusBookingForm = api;

    function initializeComponents() {
        const VueConstructor = resolveVueConstructor();
        if (!VueConstructor) {
            return;
        }
        VueConstructor.component('enplus-booking-matrix', component);
        if (global.BX && global.document) {
            global.BX.ready(function () {
                Array.prototype.forEach.call(global.document.querySelectorAll('[data-booking-form]'), function (root) {
                    return mount(root);
                });
            });
        }
    }

    if (!resolveVueConstructor() && global.BX && typeof global.BX.loadExt === 'function') {
        global.BX.loadExt('ui.vue').then(initializeComponents);
    } else {
        initializeComponents();
    }})(typeof window !== 'undefined' ? window : globalThis);
