(function (global) {
    'use strict';

    const DEFAULT_DEBOUNCE_DELAY = 300;
    const MONTH_NAMES = [
        'Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь',
        'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'
    ];
    const WEEKDAY_SHORT = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];
    const WEEKDAY_LONG = ['понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота', 'воскресенье'];
    const MONDAY_NOTICE = 'Обратите внимание! Третьяковская галерея не работает по понедельникам.';

    function pad2(value) {
        return String(value).padStart(2, '0');
    }

    function toYmd(year, month, day) {
        return year + '-' + pad2(month) + '-' + pad2(day);
    }

    /** ISO-день недели 1 (Пн) … 7 (Вс) для даты Y-m-d без учёта часового пояса браузера. */
    function isoWeekday(ymd) {
        const parts = ymd.split('-').map(Number);
        const day = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2])).getUTCDay();

        return day === 0 ? 7 : day;
    }

    function daysInMonth(year, month) {
        return new Date(Date.UTC(year, month, 0)).getUTCDate();
    }

    function formatDate(ymd) {
        if (!ymd) {
            return '';
        }
        const parts = ymd.split('-');

        return parts[2] + '.' + parts[1] + '.' + parts[0];
    }

    /** Разбирает ДД.ММ.ГГГГ (или Y-m-d) и возвращает Y-m-d либо null для несуществующей даты. */
    function parseInputDate(text) {
        const value = String(text || '').trim();
        let match = /^(\d{1,2})\.(\d{1,2})\.(\d{4})$/.exec(value);
        let year;
        let month;
        let day;
        if (match) {
            day = Number(match[1]);
            month = Number(match[2]);
            year = Number(match[3]);
        } else {
            match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
            if (!match) {
                return null;
            }
            year = Number(match[1]);
            month = Number(match[2]);
            day = Number(match[3]);
        }
        if (month < 1 || month > 12 || day < 1 || day > daysInMonth(year, month)) {
            return null;
        }

        return toYmd(year, month, day);
    }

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
                deadlineRequestId: 0,
                today: this.initialConfig.today
                    || (this.initialConfig.dates[0] ? this.initialConfig.dates[0].date : ''),
                visibleMonth: '',
                fromText: formatDate(editBooking ? editBooking.dateFrom : ''),
                toText: formatDate(editBooking ? editBooking.dateTo : ''),
                dateInputError: '',
                mondayNotice: MONDAY_NOTICE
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
                this.syncDateTexts();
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
                    this.syncDateTexts();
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
                    this.syncDateTexts();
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
                    'booking-form__cell--today': date.date === this.today,
                    'booking-form__cell--monday': this.isMonday(date.date),
                    selected: this.isSelected(date),
                    selecting: this.isPreviewed(date),
                    'enplus-state--selected': this.isSelected(date) || this.isPreviewed(date),
                    'enplus-state--muted': ['closed', 'blocked_v01', 'past', 'horizon'].indexOf(date.status) !== -1,
                    'enplus-state--warning': date.status === 'insufficient'
                };
                classes[date.status] = true;

                return classes;
            },
            hasStock: function (date) {
                return date.status === 'available' || date.status === 'insufficient';
            },
            /** Подпись ячейки по ТЗ (US-02 AC-1): «Осталось карт» и число. */
            availabilityText: function (date) {
                if (this.hasStock(date)) {
                    return 'Осталось карт: ' + date.available;
                }
                if (date.status === 'closed') {
                    return 'Закрыто';
                }
                if (date.status === 'blocked_v01') {
                    return 'Недоступно после ' + this.deadlineLabel();
                }
                if (date.status === 'horizon') {
                    return 'За горизонтом бронирования';
                }

                return 'Дата прошла';
            },
            shortNote: function (date) {
                if (date.status === 'closed') {
                    return 'закрыто';
                }
                if (date.status === 'blocked_v01') {
                    return 'недоступно';
                }
                if (date.status === 'horizon') {
                    return 'горизонт';
                }

                return '';
            },
            deadlineLabel: function () {
                return (this.initialConfig.deadlineHour || 16) + ':00 мск';
            },
            cellTitle: function (date) {
                const parts = [this.formatDateLong(date.date) + ': ' + this.availabilityText(date)];
                if (date.status === 'horizon') {
                    parts.push(this.horizonMessage());
                }
                if (this.isMonday(date.date)) {
                    parts.push(MONDAY_NOTICE);
                }

                return parts.join('. ');
            },
            isMonday: function (ymd) {
                return isoWeekday(ymd) === 1;
            },
            formatDate: function (ymd) {
                return formatDate(ymd);
            },
            formatDateLong: function (ymd) {
                return ymd ? formatDate(ymd) + ' (' + WEEKDAY_LONG[isoWeekday(ymd) - 1] + ')' : '';
            },
            horizonDays: function () {
                if (!this.today || !this.maxDate) {
                    return 7;
                }

                return Math.round((Date.parse(this.maxDate + 'T00:00:00Z') - Date.parse(this.today + 'T00:00:00Z')) / 86400000);
            },
            horizonMessage: function () {
                return 'Бронирование не далее ' + this.horizonDays() + ' календарных дней от сегодня'
                    + (this.maxDate ? ' (до ' + formatDate(this.maxDate) + ')' : '');
            },
            /* ---------- месячная сетка ---------- */
            initialMonth: function () {
                const anchor = this.dateFrom && (!this.today || this.dateFrom >= this.today) ? this.dateFrom : this.today;

                return anchor ? anchor.slice(0, 7) : '';
            },
            displayMonth: function () {
                return this.visibleMonth || this.initialMonth();
            },
            minMonth: function () {
                return this.today ? this.today.slice(0, 7) : this.displayMonth();
            },
            maxMonth: function () {
                const last = this.maxDate || (this.dates.length ? this.dates[this.dates.length - 1].date : '');

                return last ? last.slice(0, 7) : this.displayMonth();
            },
            canShiftMonth: function (step) {
                const month = this.displayMonth();

                return step < 0 ? month > this.minMonth() : month < this.maxMonth();
            },
            shiftMonth: function (step) {
                if (!this.canShiftMonth(step)) {
                    return;
                }
                const parts = this.displayMonth().split('-').map(Number);
                const index = parts[0] * 12 + (parts[1] - 1) + step;
                this.visibleMonth = Math.floor(index / 12) + '-' + pad2(index % 12 + 1);
            },
            monthTitle: function () {
                const parts = this.displayMonth().split('-').map(Number);

                return MONTH_NAMES[parts[1] - 1] + ' ' + parts[0];
            },
            weekdayHeaders: function () {
                return WEEKDAY_SHORT;
            },
            /**
             * Ячейки видимого месяца: пустые до первого числа и после последнего (до полной недели),
             * даты горизонта T…T+7 — объекты из `dates` (с остатком и статусом), прочие — заглушки
             * со статусом past/horizon, которые нельзя выбрать.
             */
            calendarCells: function () {
                const month = this.displayMonth();
                if (!month) {
                    return [];
                }
                const parts = month.split('-').map(Number);
                const total = daysInMonth(parts[0], parts[1]);
                const lead = isoWeekday(month + '-01') - 1;
                const byDate = {};
                this.dates.forEach(function (date) {
                    byDate[date.date] = date;
                });
                const cells = [];
                for (let i = 0; i < lead; i++) {
                    cells.push({key: 'lead-' + i, blank: true});
                }
                for (let day = 1; day <= total; day++) {
                    const ymd = toYmd(parts[0], parts[1], day);
                    const date = byDate[ymd] || {
                        date: ymd,
                        available: 0,
                        status: this.today && ymd < this.today ? 'past' : 'horizon',
                        baseStatus: null,
                        placeholder: true
                    };
                    cells.push({key: ymd, blank: false, date: date, day: day});
                }
                while (cells.length % 7 !== 0) {
                    cells.push({key: 'tail-' + cells.length, blank: true});
                }

                return cells;
            },
            /* ---------- ручной ввод дат (US-01 AC-2) ---------- */
            syncDateTexts: function () {
                this.fromText = formatDate(this.dateFrom);
                this.toText = formatDate(this.dateTo);
                this.dateInputError = '';
            },
            onDateText: function (field, event) {
                if (field === 'from') {
                    this.fromText = event.target.value;
                } else {
                    this.toText = event.target.value;
                }
            },
            checkInputDate: function (text, label) {
                const ymd = parseInputDate(text);
                if (ymd === null) {
                    return {error: label + ': введите дату в формате ДД.ММ.ГГГГ'};
                }
                if (this.today && ymd < this.today) {
                    return {error: label + ': дата уже прошла'};
                }
                if (this.maxDate && ymd > this.maxDate) {
                    return {error: label + ' превышает горизонт. ' + this.horizonMessage()};
                }

                return {date: ymd};
            },
            applyDateTexts: function () {
                this.touchDraft();
                this.selectionError = '';
                this.dateInputError = '';
                const fromText = String(this.fromText || '').trim();
                const toText = String(this.toText || '').trim();
                if (!fromText) {
                    this.dateFrom = '';
                    this.dateTo = '';
                    if (toText) {
                        this.dateInputError = 'Укажите дату начала';
                    }
                    return false;
                }
                const from = this.checkInputDate(fromText, 'Дата начала');
                if (from.error) {
                    this.dateFrom = '';
                    this.dateTo = '';
                    this.dateInputError = from.error;
                    return false;
                }
                this.visibleMonth = from.date.slice(0, 7);
                if (!toText) {
                    const start = this.dates.find(function (date) {
                        return date.date === from.date;
                    });
                    this.dateFrom = start && this.isSelectable(start) ? from.date : '';
                    this.dateTo = '';
                    if (!this.dateFrom) {
                        this.dateInputError = 'Дата начала недоступна для выбора';
                    }
                    return Boolean(this.dateFrom);
                }
                const to = this.checkInputDate(toText, 'Дата окончания');
                if (to.error) {
                    this.dateFrom = '';
                    this.dateTo = '';
                    this.dateInputError = to.error;
                    return false;
                }
                if (to.date < from.date) {
                    this.dateFrom = '';
                    this.dateTo = '';
                    this.dateInputError = 'Дата окончания раньше даты начала';
                    return false;
                }
                if (!this.commitRange(from.date, to.date)) {
                    this.dateFrom = '';
                    this.dateTo = '';
                    this.dateInputError = this.selectionError;
                    this.selectionError = '';
                    return false;
                }
                this.syncDateTexts();

                return true;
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
                    || Boolean(this.dateInputError)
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
                    this.syncDateTexts();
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
                if (this.dateInputError) {
                    return this.dateInputError;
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
                <div class="booking-form__layout">
                    <section class="booking-form__calendar" aria-label="Календарь бронирования">
                        <p class="booking-form__hint enplus-state--muted">Выберите начало и конец двумя кликами или тапами либо введите даты в поля формы. На компьютере можно протянуть указатель по датам.</p>
                        <div class="booking-form__legend" aria-label="Легенда">
                            <span class="a-tag a-tag--mini enplus-status--success"><i class="available"></i><span class="a-tag__label">Доступно</span></span>
                            <span class="a-tag a-tag--mini enplus-status--warning"><i class="insufficient"></i><span class="a-tag__label">Недостаточно карт</span></span>
                            <span class="a-tag a-tag--mini enplus-status--muted"><i class="closed"></i><span class="a-tag__label">Закрыто</span></span>
                            <span class="a-tag a-tag--mini enplus-status--selected"><i class="selected"></i><span class="a-tag__label">Выбрано</span></span>
                            <span class="a-tag a-tag--mini enplus-status--muted"><i class="horizon"></i><span class="a-tag__label">За горизонтом T+{{ horizonDays() }}</span></span>
                        </div>
                        <div class="booking-form__month-nav" data-booking-month-nav>
                            <button class="a-button a-button--stroke a-button--medium booking-form__month-button" type="button" :disabled="!canShiftMonth(-1)" @click="shiftMonth(-1)" aria-label="Предыдущий месяц" data-booking-month-prev>
                                <span class="a-button__label">‹</span>
                            </button>
                            <h3 class="h5 booking-form__month-title" aria-live="polite" data-booking-month-title>{{ monthTitle() }}</h3>
                            <button class="a-button a-button--stroke a-button--medium booking-form__month-button" type="button" :disabled="!canShiftMonth(1)" @click="shiftMonth(1)" aria-label="Следующий месяц" data-booking-month-next>
                                <span class="a-button__label">›</span>
                            </button>
                        </div>
                        <div class="booking-form__weekdays" aria-hidden="true">
                            <span v-for="weekday in weekdayHeaders()" :key="weekday" class="booking-form__weekday-head">{{ weekday }}</span>
                        </div>
                        <div class="booking-form__matrix" role="group" aria-label="Доступность карт по датам" data-booking-month-grid>
                            <template v-for="cell in calendarCells()">
                                <span v-if="cell.blank" :key="cell.key" class="booking-form__blank" aria-hidden="true"></span>
                                <button
                                    v-else
                                    :key="cell.key"
                                    type="button"
                                    :class="cellClass(cell.date)"
                                    :data-date="cell.date.date"
                                    :disabled="!isSelectable(cell.date)"
                                    :aria-pressed="isSelected(cell.date) ? 'true' : 'false'"
                                    :aria-label="cellTitle(cell.date)"
                                    :title="cellTitle(cell.date)"
                                    @click="onCellClick(cell.date)"
                                    @mousedown="startDrag(cell.date, $event)"
                                    @mouseover="enterDrag(cell.date)"
                                    @mouseup="finishDrag(cell.date)"
                                    @touchstart="startTouch(cell.date, $event)"
                                    @touchmove="moveTouch"
                                    @touchend="finishTouch(cell.date, $event)"
                                    @touchcancel="cancelTouch"
                                >
                                    <span class="booking-form__date">{{ cell.day }}<span class="booking-form__monday-badge" v-if="isMonday(cell.date.date)" aria-hidden="true">!</span></span>
                                    <span class="booking-form__available" v-if="hasStock(cell.date)"><span class="booking-form__available-label">Осталось карт: </span>{{ cell.date.available }}</span>
                                    <span class="booking-form__note" v-else>{{ shortNote(cell.date) }}</span>
                                </button>
                            </template>
                        </div>
                        <p class="booking-form__warning enplus-state--warning" v-if="closedDatesInRange().length" data-booking-v04 role="alert">
                            Внимание: в выбранном диапазоне есть закрытые даты. Это не блокирует продолжение.
                        </p>
                    </section>
                    <div class="booking-form__side">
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
                            <div class="a-control a-control--default booking-form__control" :class="{'a-control--error': dateInputError}">
                                <span class="a-control__label">Дата начала</span>
                                <label class="a-control__inner-wrapper">
                                    <input class="a-input a-input__target booking-form__date-field" type="text" name="date_from" inputmode="numeric" placeholder="ДД.ММ.ГГГГ" autocomplete="off" :value="fromText" data-booking-date-from @input="onDateText('from', $event)" @change="applyDateTexts">
                                </label>
                            </div>
                            <div class="a-control a-control--default booking-form__control" :class="{'a-control--error': dateInputError}">
                                <span class="a-control__label">Дата окончания</span>
                                <label class="a-control__inner-wrapper">
                                    <input class="a-input a-input__target booking-form__date-field" type="text" name="date_to" inputmode="numeric" placeholder="ДД.ММ.ГГГГ" autocomplete="off" :value="toText" data-booking-date-to @input="onDateText('to', $event)" @change="applyDateTexts">
                                </label>
                            </div>
                        </div>
                        <section class="a-card a-card--main-page booking-form__comparison" v-if="editBooking" data-booking-old-new aria-label="Подтверждение изменений">
                            <h3 class="h5">Проверьте изменения</h3>
                            <table>
                                <thead><tr><th scope="col">Параметр</th><th scope="col">Было</th><th scope="col">Станет</th></tr></thead>
                                <tbody>
                                    <tr><th scope="row">Начало</th><td data-old-from>{{ formatDate(editBooking.dateFrom) }}</td><td data-new-from>{{ formatDate(dateFrom) }}</td></tr>
                                    <tr><th scope="row">Окончание</th><td data-old-to>{{ formatDate(editBooking.dateTo) }}</td><td data-new-to>{{ formatDate(dateTo) }}</td></tr>
                                    <tr><th scope="row">Количество</th><td data-old-qty>{{ editBooking.cardQty }}</td><td data-new-qty>{{ qty }}</td></tr>
                                    <tr><th scope="row">Возврат</th><td>{{ formatDate(editBooking.returnDate) }}</td><td>{{ formatDate(returnDatePreview) }}</td></tr>
                                </tbody>
                            </table>
                        </section>
                        <p class="booking-form__return enplus-state--muted" v-if="returnDatePreview" data-booking-return>Срок возврата: <strong>{{ formatDateLong(returnDatePreview) }}</strong></p>
                        <p class="booking-form__warning booking-form__monday enplus-state--warning" data-booking-monday-notice>{{ mondayNotice }}</p>
                        <p class="booking-form__status enplus-state--muted" role="status" aria-live="polite" data-booking-status>{{ statusText() }}</p>
                        <button class="a-button a-button--accent a-button--big booking-form__save" v-if="editBooking" type="button" :disabled="saving" @click="saveUpdate" data-booking-save>
                            <span class="a-button__label">{{ saving ? 'Сохранение…' : 'Сохранить изменения' }}</span>
                        </button>
                        <p class="enplus-state--success" v-if="editBooking" role="status" data-booking-update-success>{{ updateSuccess }}</p>
                        <button class="a-button a-button--accent a-button--big booking-form__save" v-if="!editBooking" type="button" :disabled="submitDisabled()" @click="submitBooking" data-booking-create>
                            <span class="a-button__label">{{ saving ? 'Создание…' : 'Забронировать' }}</span>
                        </button>
                        <p class="booking-form__warning booking-form__active-booking enplus-state--warning" v-if="!editBooking && hasActiveBooking" data-booking-active><strong>Создание брони недоступно</strong>У вас уже есть активная бронь.</p>
                        <p class="enplus-state--success" role="status" data-booking-create-success>{{ createSuccess }}</p>
                    </div>
                </div>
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
