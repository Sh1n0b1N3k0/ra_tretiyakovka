(function (global) {
    'use strict';

    function parseVkEmails(value) {
        if (Array.isArray(value)) {
            return value;
        }
        if (typeof value !== 'string' || value.trim() === '') {
            return [];
        }
        try {
            const parsed = JSON.parse(value);
            return Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            return [];
        }
    }

    function normalizeVkEmails(value) {
        const emails = [];
        parseVkEmails(value).forEach(function (item) {
            if (typeof item !== 'string') {
                return;
            }
            const email = item.trim().toLowerCase();
            if (email !== '' && emails.indexOf(email) === -1) {
                emails.push(email);
            }
        });

        return emails;
    }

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
            },
            initialSettings: {
                type: Object,
                required: false,
                default: function () {
                    return {};
                }
            }
        },
        data: function () {
            const initialVkEmails = normalizeVkEmails((this.initialSettings || {}).vk_emails);
            return {
                items: this.initialItems.map(this.createItem),
                closedDates: (this.initialClosedDates || []).map(this.createClosedDate.bind(this)),
                newClosedDate: '',
                closedDateBusy: false,
                closedDateStatus: '',
                closedDateMessage: '',
                calendarFile: null,
                calendarPreview: null,
                calendarUploadState: 'idle',
                calendarUploadProgress: 0,
                calendarError: '',
                calendarSuccess: '',
                calendarDragActive: false,
                backupEmail: String((this.initialSettings || {}).backup_email || ''),
                savedBackupEmail: String((this.initialSettings || {}).backup_email || ''),
                emailState: 'idle',
                emailMessage: '',
                emailBusy: false,
                archiveDays: String((this.initialSettings || {}).archive_days ?? ''),
                savedArchiveDays: String((this.initialSettings || {}).archive_days ?? ''),
                archiveState: 'idle',
                archiveMessage: '',
                archiveBusy: false,
                vkEmails: initialVkEmails,
                savedVkEmails: initialVkEmails.slice(),
                newVkEmail: '',
                vkEmailState: 'idle',
                vkEmailMessage: '',
                vkEmailBusy: false
            };
        },
        computed: {
            sortedClosedDates: function () {
                return this.closedDates.slice().sort(function (left, right) {
                    return left.date.localeCompare(right.date);
                });
            },
            calendarPreviewRows: function () {
                if (!this.calendarPreview) {
                    return [];
                }

                const newDates = this.calendarPreview.new_dates || [];

                return (this.calendarPreview.dates || []).slice().sort().map(function (date) {
                    return {
                        date: date,
                        displayDate: date.slice(8, 10) + '.' + date.slice(5, 7) + '.' + date.slice(0, 4),
                        isNew: newDates.indexOf(date) !== -1
                    };
                });
            },
            canApplyCalendar: function () {
                return this.calendarUploadState === 'preview'
                    && this.calendarPreview !== null
                    && this.calendarFile !== null;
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

                return global.BX.ajax.runAction('enplus:booking.NsiController.closeddateAdd', {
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

                return global.BX.ajax.runAction('enplus:booking.NsiController.closeddateDelete', {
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
            openCalendarFilePicker: function () {
                if (this.calendarUploadState === 'uploading' || this.calendarUploadState === 'applying') {
                    return;
                }

                this.$refs.calendarFileInput.click();
            },
            onCalendarFileChange: function (event) {
                const file = event.target.files && event.target.files[0];

                if (file) {
                    this.selectCalendarFile(file);
                }
            },
            onCalendarDragOver: function (event) {
                event.preventDefault();

                if (this.calendarUploadState !== 'uploading' && this.calendarUploadState !== 'applying') {
                    this.calendarDragActive = true;
                }
            },
            onCalendarDragLeave: function () {
                this.calendarDragActive = false;
            },
            onCalendarDrop: function (event) {
                event.preventDefault();
                this.calendarDragActive = false;

                if (this.calendarUploadState === 'uploading' || this.calendarUploadState === 'applying') {
                    return;
                }

                const file = event.dataTransfer.files && event.dataTransfer.files[0];

                if (file) {
                    this.selectCalendarFile(file);
                }
            },
            selectCalendarFile: function (file) {
                this.calendarPreview = null;
                this.calendarError = '';
                this.calendarSuccess = '';
                this.calendarUploadProgress = 0;

                if (!/\.(?:xml|json|ics)$/i.test(file.name || '')) {
                    this.calendarFile = file;
                    this.calendarUploadState = 'error';
                    this.calendarError = 'Неподдерживаемый формат файла. Допустимы: XML, JSON, iCal';
                    return;
                }

                this.calendarFile = file;
                this.calendarUploadState = 'uploading';

                return this.uploadCalendarFile(file, false).then(function (preview) {
                    if (this.calendarUploadState !== 'uploading') {
                        return;
                    }

                    this.calendarPreview = preview;
                    this.calendarUploadProgress = 100;
                    this.calendarUploadState = 'preview';
                }.bind(this)).catch(function (error) {
                    if (this.calendarUploadState === 'idle') {
                        return;
                    }

                    this.calendarPreview = null;
                    this.calendarUploadState = 'error';
                    this.calendarError = this.errorMessage(error);
                }.bind(this));
            },
            uploadCalendarFile: function (file, apply) {
                const formData = new global.FormData();
                formData.append('file', file);
                formData.append('apply', apply ? '1' : '0');

                if (typeof global.BX.bitrix_sessid === 'function') {
                    formData.append('sessid', global.BX.bitrix_sessid());
                }

                return new Promise(function (resolve, reject) {
                    const request = new global.XMLHttpRequest();
                    this._calendarRequest = request;
                    request.open(
                        'POST',
                        '/bitrix/services/main/ajax.php?action=enplus:booking.NsiController.calendarUpload',
                        true
                    );
                    request.setRequestHeader('Accept', 'application/json');

                    if (request.upload) {
                        request.upload.onprogress = function (event) {
                            if (event.lengthComputable && event.total > 0) {
                                this.calendarUploadProgress = Math.min(
                                    100,
                                    Math.round(event.loaded / event.total * 100)
                                );
                            }
                        }.bind(this);
                    }

                    request.onload = function () {
                        if (this._calendarRequest === request) {
                            this._calendarRequest = null;
                        }

                        let payload;

                        try {
                            payload = request.response && typeof request.response === 'object'
                                ? request.response
                                : JSON.parse(request.responseText);
                        } catch (error) {
                            reject(new Error('Некорректный ответ сервера'));
                            return;
                        }

                        if (request.status >= 200 && request.status < 300 && payload.status === 'success') {
                            resolve(payload.data);
                            return;
                        }

                        reject({
                            errors: payload.errors || [{message: payload.message || 'Ошибка загрузки файла'}]
                        });
                    }.bind(this);
                    request.onerror = function () {
                        reject(new Error('Ошибка загрузки файла'));
                    };
                    request.onabort = function () {
                        reject(new Error('Загрузка отменена'));
                    };
                    request.send(formData);
                }.bind(this));
            },
            applyCalendarImport: function () {
                if (!this.canApplyCalendar) {
                    return;
                }

                this.calendarUploadState = 'applying';
                this.calendarUploadProgress = 0;
                this.calendarError = '';
                this.calendarSuccess = '';

                return this.uploadCalendarFile(this.calendarFile, true).then(function (result) {
                    const addedDates = result.new_dates || [];
                    this.mergeImportedClosedDates(addedDates);

                    if (addedDates.length > 0) {
                        this.clearAvailabilityCache();
                    }

                    this.calendarPreview = Object.assign({}, result, {
                        new_dates: [],
                        existing_dates: (result.dates || []).slice(),
                        new: 0,
                        existing: (result.dates || []).length
                    });
                    this.calendarUploadProgress = 100;
                    this.calendarUploadState = 'preview';
                    this.calendarSuccess = result.added > 0
                        ? 'Добавлено нерабочих дней: ' + result.added
                        : 'Новых дат нет; закрытые даты не изменены';
                }.bind(this)).catch(function (error) {
                    if (this.calendarUploadState === 'idle') {
                        return;
                    }

                    this.calendarUploadState = this.calendarPreview ? 'preview' : 'error';
                    this.calendarError = this.errorMessage(error);
                }.bind(this));
            },
            mergeImportedClosedDates: function (dates) {
                dates.forEach(function (date) {
                    const exists = this.closedDates.some(function (item) {
                        return item.date === date;
                    });

                    if (!exists) {
                        this.closedDates.push(this.createClosedDate({
                            date: date,
                            source: 'import',
                            note: 'Импорт производственного календаря'
                        }));
                    }
                }, this);
            },
            cancelCalendarImport: function () {
                this.calendarUploadState = 'idle';
                this.calendarDragActive = false;

                if (this._calendarRequest) {
                    this._calendarRequest.abort();
                    this._calendarRequest = null;
                }

                this.calendarFile = null;
                this.calendarPreview = null;
                this.calendarUploadProgress = 0;
                this.calendarError = '';
                this.calendarSuccess = '';

                if (this.$refs.calendarFileInput) {
                    this.$refs.calendarFileInput.value = '';
                }
            },
            saveArchiveDays: function () {
                const value = String(this.archiveDays || '').trim();
                if (!/^\d+$/.test(value)) {
                    this.archiveState = 'error';
                    this.archiveMessage = 'Введите целое неотрицательное число дней';
                    return;
                }
                if (this.archiveBusy) {
                    return;
                }

                this.archiveBusy = true;
                this.archiveState = 'saving';
                this.archiveMessage = '';
                return global.BX.ajax.runAction('enplus:booking.NsiController.settingsUpdate', {
                    data: {settings: {archive_days: Number(value)}}
                }).then(function (response) {
                    this.archiveDays = String(response.data.archive_days);
                    this.savedArchiveDays = String(response.data.archive_days);
                    this.archiveBusy = false;
                    this.archiveState = 'saved';
                    this.archiveMessage = 'Порог архивирования сохранён';
                }.bind(this)).catch(function (error) {
                    this.archiveBusy = false;
                    this.archiveState = 'error';
                    this.archiveMessage = this.errorMessage(error);
                }.bind(this));
            },
            onVkEmailsInput: function () {
                this.vkEmailState = 'idle';
                this.vkEmailMessage = '';
            },
            addVkEmail: function () {
                if (this.vkEmailBusy) {
                    return;
                }

                const email = String(this.newVkEmail || '').trim().toLowerCase();
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                    this.vkEmailState = 'error';
                    this.vkEmailMessage = 'Введите корректный email';
                    return;
                }
                if (this.vkEmails.indexOf(email) !== -1) {
                    this.vkEmailState = 'error';
                    this.vkEmailMessage = 'Этот адрес уже есть в списке';
                    return;
                }

                this.vkEmails.push(email);
                this.newVkEmail = '';
                this.vkEmailState = 'idle';
                this.vkEmailMessage = '';
            },
            removeVkEmail: function (email) {
                if (this.vkEmailBusy) {
                    return;
                }

                this.vkEmails = this.vkEmails.filter(function (item) {
                    return item !== email;
                });
                this.vkEmailState = 'idle';
                this.vkEmailMessage = '';
            },
            saveVkEmails: function () {
                if (this.vkEmailBusy) {
                    return;
                }

                const emails = normalizeVkEmails(this.vkEmails);
                if (emails.some(function (email) {
                    return !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
                })) {
                    this.vkEmailState = 'error';
                    this.vkEmailMessage = 'Список содержит некорректный email';
                    return;
                }

                this.vkEmails = emails.slice();
                this.vkEmailBusy = true;
                this.vkEmailState = 'saving';
                this.vkEmailMessage = '';
                return global.BX.ajax.runAction('enplus:booking.NsiController.vkemailUpdate', {
                    data: {emails: emails}
                }).then(function (response) {
                    const saved = normalizeVkEmails(response.data.emails || response.data.vk_emails);
                    this.vkEmails = saved.slice();
                    this.savedVkEmails = saved.slice();
                    this.vkEmailBusy = false;
                    this.vkEmailState = 'saved';
                    this.vkEmailMessage = 'Список получателей копий сохранён';
                }.bind(this)).catch(function (error) {
                    this.vkEmailBusy = false;
                    this.vkEmailState = 'error';
                    this.vkEmailMessage = this.errorMessage(error);
                }.bind(this));
            },
            onBackupEmailInput: function () {
                this.emailState = 'idle';
                this.emailMessage = '';
            },
            saveBackupEmail: function () {
                const email = String(this.backupEmail || '').trim();

                if (email !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                    this.emailState = 'error';
                    this.emailMessage = 'Введите корректный резервный email';
                    return;
                }
                if (this.emailBusy) {
                    return;
                }

                this.emailBusy = true;
                this.emailState = 'saving';
                this.emailMessage = '';

                return global.BX.ajax.runAction('enplus:booking.NsiController.settingsUpdate', {
                    data: {settings: {backup_email: email}}
                }).then(function (response) {
                    this.backupEmail = response.data.backup_email;
                    this.savedBackupEmail = response.data.backup_email;
                    this.emailBusy = false;
                    this.emailState = 'saved';
                    this.emailMessage = 'Резервный email сохранён';
                }.bind(this)).catch(function (error) {
                    this.emailBusy = false;
                    this.emailState = 'error';
                    this.emailMessage = this.errorMessage(error);
                }.bind(this));
            },
            sendTestEmail: function () {
                if (this.emailBusy) {
                    return;
                }
                if (this.savedBackupEmail === '') {
                    this.emailState = 'error';
                    this.emailMessage = 'Сначала сохраните резервный email';
                    return;
                }
                if (String(this.backupEmail || '').trim() !== this.savedBackupEmail) {
                    this.emailState = 'error';
                    this.emailMessage = 'Сохраните изменённый email перед тестовой рассылкой';
                    return;
                }

                this.emailBusy = true;
                this.emailState = 'sending';
                this.emailMessage = '';

                return global.BX.ajax.runAction('enplus:booking.NsiController.testEmail', {data: {}})
                    .then(function (response) {
                        this.emailBusy = false;
                        this.emailState = 'success';
                        this.emailMessage = response.data.message
                            || 'Тестовое письмо поставлено в очередь';
                    }.bind(this))
                    .catch(function (error) {
                        this.emailBusy = false;
                        this.emailState = 'error';
                        this.emailMessage = this.errorMessage(error);
                    }.bind(this));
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
                return this.onTotalBlur(item, event);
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

                return global.BX.ajax.runAction('enplus:booking.NsiController.stockUpdate', {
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
            <div class="nsi-panel enplus-ui">
                <div class="a-card nsi-panel__stock-table" v-if="items.length">
                    <table class="nsi-panel__table">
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
                            <div class="a-control a-control--default" :class="{'a-control--error': item.status === 'error'}">
                                <div class="a-control__inner-wrapper">
                                    <span
                                        class="a-input a-input__target nsi-panel__editor"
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
                                </div>
                            </div>
                        </td>
                        <td class="nsi-panel__available">{{ item.available }}</td>
                        <td class="nsi-panel__reserved">{{ item.reserved }}</td>
                        <td>
                            <span
                                class="a-tag a-tag--mini enplus-pill nsi-panel__status"
                                :class="'enplus-status--' + (item.status === 'error' ? 'error' : (item.status === 'saved' ? 'success' : (item.dirty ? 'warning' : 'muted')))"
                                role="status"
                                aria-live="polite"
                                :data-state="item.status"
                            ><span class="a-tag__label">{{ statusText(item) }}</span></span>
                        </td>
                    </tr>
                    </tbody>
                </table>
                </div>
                <p class="a-card a-card--main-page nsi-panel__empty enplus-state--muted" v-else>Нет данных об остатках.</p>

                <section class="a-card a-card--main-page nsi-panel__closed-dates" aria-labelledby="nsi-closed-dates-title">
                    <h3 id="nsi-closed-dates-title">Закрытые даты</h3>
                    <div class="nsi-panel__closed-date-form">
                        <div class="a-control a-control--default nsi-panel__date-control">
                            <span class="a-control__label">Новая закрытая дата</span>
                            <label class="a-control__inner-wrapper">
                                <input
                                    ref="closedDateInput"
                                    class="a-input a-input__target nsi-panel__date-input"
                                    type="text"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    placeholder="ДД.ММ.ГГГГ"
                                    aria-label="Новая закрытая дата"
                                    v-model="newClosedDate"
                                    @focus="openClosedDateCalendar"
                                >
                            </label>
                        </div>
                        <button type="button" class="a-button a-button--stroke a-button--medium nsi-panel__button" @click="openClosedDateCalendar">
                            <span class="a-button__label">Календарь</span>
                        </button>
                        <button
                            type="button"
                            class="a-button a-button--accent a-button--big nsi-panel__button nsi-panel__button--primary"
                            :disabled="closedDateBusy"
                            @click="requestAddClosedDate"
                        ><span class="a-button__label">+ Добавить дату</span></button>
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
                            <time class="a-tag a-tag--mini enplus-pill enplus-status--muted" :datetime="item.date"><span class="a-tag__label">{{ item.displayDate }}</span></time>
                            <button
                                type="button"
                                class="a-button a-button--stroke-accent a-button--medium nsi-panel__button nsi-panel__button--danger"
                                :disabled="item.deleting || closedDateBusy"
                                @click="requestDeleteClosedDate(item)"
                            ><span class="a-button__label">{{ item.deleting ? 'Удаление…' : 'Удалить' }}</span></button>
                        </li>
                    </ul>
                    <p class="a-card a-card--main-page nsi-panel__empty enplus-state--muted" v-else>Нет закрытых дат.</p>
                </section>

                <section class="a-card a-card--main-page nsi-panel__calendar-import" aria-labelledby="nsi-calendar-import-title">
                    <h3 id="nsi-calendar-import-title">Импорт производственного календаря</h3>
                    <div
                        ref="calendarDropzone"
                        class="a-card nsi-panel__calendar-dropzone"
                        :class="{active: calendarDragActive}"
                        role="button"
                        tabindex="0"
                        aria-label="Загрузить XML, JSON или iCal календарь"
                        @click="openCalendarFilePicker"
                        @keydown.enter.prevent="openCalendarFilePicker"
                        @keydown.space.prevent="openCalendarFilePicker"
                        @dragover="onCalendarDragOver"
                        @dragleave="onCalendarDragLeave"
                        @drop="onCalendarDrop"
                    >
                        <input
                            ref="calendarFileInput"
                            class="nsi-panel__calendar-file-input"
                            type="file"
                            accept=".xml,.json,.ics,application/xml,text/xml,application/json,text/calendar"
                            aria-label="Файл производственного календаря"
                            @change="onCalendarFileChange"
                        >
                        <span>Перетащите файл сюда или нажмите для выбора</span>
                        <small>XML · JSON · iCal</small>
                    </div>
                    <div
                        class="nsi-panel__calendar-progress"
                        role="progressbar"
                        aria-label="Прогресс загрузки календаря"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-valuenow="calendarUploadProgress"
                        v-if="calendarUploadState === 'uploading' || calendarUploadState === 'applying'"
                    >
                        <div
                            class="nsi-panel__calendar-progress-value"
                            :style="{width: calendarUploadProgress + '%'}"
                        ></div>
                        <span>{{ calendarUploadProgress }}%</span>
                    </div>
                    <p class="nsi-panel__calendar-error enplus-state--error" role="alert" v-if="calendarError">{{ calendarError }}</p>
                    <p class="nsi-panel__calendar-success enplus-state--success" role="status" v-if="calendarSuccess">{{ calendarSuccess }}</p>
                    <div class="a-card a-card--main-page nsi-panel__calendar-preview" v-if="calendarPreview">
                        <p>
                            Найдено нерабочих дней: {{ calendarPreview.found }};
                            Новых: {{ calendarPreview.new }};
                            Уже в системе: {{ calendarPreview.existing }}
                        </p>
                        <table class="nsi-panel__table">
                            <thead>
                            <tr><th scope="col">Дата</th><th scope="col">Состояние</th></tr>
                            </thead>
                            <tbody>
                            <tr
                                v-for="row in calendarPreviewRows"
                                :key="row.date"
                                :class="row.isNew ? 'calendar-date-new' : 'calendar-date-existing'"
                                :data-date="row.date"
                            >
                                <td><time :datetime="row.date">{{ row.displayDate }}</time></td>
                                <td><span class="a-tag a-tag--mini enplus-pill" :class="row.isNew ? 'enplus-status--success' : 'enplus-status--muted'"><span class="a-tag__label">{{ row.isNew ? 'Новая' : 'Уже в системе' }}</span></span></td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="nsi-panel__calendar-actions" v-if="calendarFile">
                        <button
                            type="button"
                            class="a-button a-button--accent a-button--big nsi-panel__button nsi-panel__button--primary nsi-panel__calendar-apply"
                            :disabled="!canApplyCalendar"
                            @click="applyCalendarImport"
                        ><span class="a-button__label">{{ calendarUploadState === 'applying' ? 'Применение…' : 'Применить' }}</span></button>
                        <button
                            type="button"
                            class="a-button a-button--stroke a-button--medium nsi-panel__button nsi-panel__calendar-cancel"
                            @click="cancelCalendarImport"
                        ><span class="a-button__label">Отменить</span></button>
                    </div>
                </section>

                <section class="a-card a-card--main-page nsi-panel__backup-email" aria-labelledby="nsi-backup-email-title">
                    <h3 id="nsi-backup-email-title">Уведомления</h3>
                    <div class="nsi-panel__backup-email-form">
                        <div class="a-control a-control--default nsi-panel__backup-email-control">
                            <label class="a-control__label" for="nsi-backup-email-input">Резервный email администратора</label>
                            <label class="a-control__inner-wrapper" for="nsi-backup-email-input">
                                <input
                                    id="nsi-backup-email-input"
                                    class="a-input a-input__target nsi-panel__backup-email-input"
                                    type="email"
                                    autocomplete="email"
                                    placeholder="admin@example.com"
                                    v-model="backupEmail"
                                    :disabled="emailBusy"
                                    @input="onBackupEmailInput"
                                >
                            </label>
                        </div>
                        <button
                            type="button"
                            class="a-button a-button--stroke a-button--medium nsi-panel__button nsi-panel__backup-email-save"
                            :disabled="emailBusy"
                            @click="saveBackupEmail"
                        ><span class="a-button__label">{{ emailState === 'saving' ? 'Сохранение…' : 'Сохранить' }}</span></button>
                        <button
                            type="button"
                            class="a-button a-button--accent a-button--big nsi-panel__button nsi-panel__button--primary nsi-panel__test-email"
                            :disabled="emailBusy || !savedBackupEmail"
                            @click="sendTestEmail"
                        ><span class="a-button__label">{{ emailState === 'sending' ? 'Отправка…' : 'Тестовая рассылка' }}</span></button>
                    </div>
                    <p
                        class="nsi-panel__backup-email-status"
                        role="status"
                        aria-live="polite"
                        :data-state="emailState"
                    >{{ emailMessage }}</p>
                </section>

                <section class="a-card a-card--main-page nsi-panel__vk-emails" aria-labelledby="nsi-vk-emails-title">
                    <h3 id="nsi-vk-emails-title">Группа уведомлений</h3>
                    <p>Адреса получателей копий уведомлений T-01, T-02 и T-03.</p>
                    <ul class="nsi-panel__vk-emails-list" v-if="vkEmails.length">
                        <li v-for="email in vkEmails" :key="email" class="nsi-panel__vk-email-item">
                            <span class="a-tag a-tag--main-bg enplus-pill"><span class="a-tag__label">{{ email }}</span></span>
                            <button
                                type="button"
                                class="a-button a-button--stroke a-button--medium nsi-panel__button nsi-panel__vk-email-remove"
                                :aria-label="'Удалить ' + email"
                                :disabled="vkEmailBusy"
                                @click="removeVkEmail(email)"
                            ><span class="a-button__label">Удалить</span></button>
                        </li>
                    </ul>
                    <p class="nsi-panel__vk-emails-empty" v-else>Адреса не добавлены</p>
                    <div class="nsi-panel__vk-email-add-form">
                        <div class="a-control a-control--default nsi-panel__vk-email-control">
                            <label class="a-control__label" for="nsi-vk-email-input">Новый email</label>
                            <label class="a-control__inner-wrapper" for="nsi-vk-email-input">
                                <input
                                    id="nsi-vk-email-input"
                                    class="a-input a-input__target nsi-panel__vk-email-input"
                                    type="email"
                                    autocomplete="email"
                                    spellcheck="false"
                                    placeholder="communications@example.com"
                                    v-model="newVkEmail"
                                    :disabled="vkEmailBusy"
                                    @input="onVkEmailsInput"
                                    @keyup.enter="addVkEmail"
                                >
                            </label>
                        </div>
                        <button
                            type="button"
                            class="a-button a-button--stroke a-button--medium nsi-panel__button nsi-panel__vk-email-add"
                            :disabled="vkEmailBusy"
                            @click="addVkEmail"
                        ><span class="a-button__label">Добавить</span></button>
                    </div>
                    <button
                        type="button"
                        class="a-button a-button--stroke a-button--medium nsi-panel__button nsi-panel__vk-emails-save"
                        :disabled="vkEmailBusy"
                        @click="saveVkEmails"
                    ><span class="a-button__label">{{ vkEmailState === 'saving' ? 'Сохранение…' : 'Сохранить список' }}</span></button>
                    <p
                        class="nsi-panel__vk-emails-status"
                        :role="vkEmailState === 'error' ? 'alert' : 'status'"
                        aria-live="polite"
                        :data-state="vkEmailState"
                    >{{ vkEmailMessage }}</p>
                </section>

                <section class="a-card a-card--main-page nsi-panel__archive-settings" aria-labelledby="nsi-archive-settings-title">
                    <h3 id="nsi-archive-settings-title">Архивирование</h3>
                    <div class="a-control a-control--default nsi-panel__archive-control">
                        <label class="a-control__label" for="nsi-archive-days-input">Дней после окончания брони до архивирования</label>
                        <label class="a-control__inner-wrapper" for="nsi-archive-days-input">
                            <input
                                id="nsi-archive-days-input"
                                class="a-input a-input__target nsi-panel__archive-days"
                                type="number"
                                min="0"
                                step="1"
                                v-model="archiveDays"
                                :disabled="archiveBusy"
                            >
                        </label>
                    </div>
                    <button
                        type="button"
                        class="a-button a-button--stroke a-button--medium nsi-panel__button nsi-panel__archive-save"
                        :disabled="archiveBusy"
                        @click="saveArchiveDays"
                    ><span class="a-button__label">{{ archiveState === 'saving' ? 'Сохранение…' : 'Сохранить порог' }}</span></button>
                    <p role="status" :data-state="archiveState">{{ archiveMessage }}</p>
                </section>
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
        const source = root.querySelector('[data-nsi-panel-items]');
        const closedDatesSource = root.querySelector('[data-nsi-panel-closed-dates]');
        const settingsSource = root.querySelector('[data-nsi-panel-settings]');
        const initialItems = JSON.parse(source.textContent);
        const initialClosedDates = closedDatesSource ? JSON.parse(closedDatesSource.textContent) : [];
        const initialSettings = settingsSource ? JSON.parse(settingsSource.textContent) : {};

        return new (resolveVueConstructor())({
            render: function (createElement) {
                return createElement(component, {
                    props: {
                        initialItems: initialItems,
                        initialClosedDates: initialClosedDates,
                        initialSettings: initialSettings
                    }
                });
            }
        }).$mount(root);
    }

    const api = {
        component: component,
        mount: mount,
        resolveVueConstructor: resolveVueConstructor
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }

    global.EnplusNsiPanel = api;

    function initializeComponents() {
        const VueConstructor = resolveVueConstructor();
        if (!VueConstructor) {
            return;
        }
        VueConstructor.component('enplus-nsi-stock-table', component);
        if (global.BX && global.document) {
            global.BX.ready(function () {
                Array.prototype.forEach.call(global.document.querySelectorAll('[data-nsi-panel]'), function (root) {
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
