(function () {
    'use strict';

    const messages = window.sbsCalendarMessages || {};
    const t = text => messages[text] === undefined ? text : messages[text];
    const dayMs = 86400000;
    const toDate = value => new Date(value + 'T00:00:00Z');
    const iso = value => value.toISOString().slice(0, 10);
    const offset = (value, days) => new Date(value.getTime() + days * dayMs);
    const weekday = value => (value.getUTCDay() + 6) % 7;
    const format = (value, options) => new Intl.DateTimeFormat(messages.locale || 'en-GB', {...options, timeZone: 'UTC'}).format(value);

    function init(root) {
        const date = root.querySelector('.sbs-cal-date');
        const duration = root.querySelector('.sbs-cal-duration');
        const department = root.querySelector('.sbs-cal-department');
        const employee = root.querySelector('.sbs-cal-employee');
        const employees = Array.from(employee.options).slice(1);
        const slots = root.querySelector('.sbs-cal-slots');
        const status = root.querySelector('.sbs-cal-status');
        const form = root.querySelector('.sbs-cal-form');
        const view = root.querySelector('.sbs-cal-view');
        const period = root.querySelector('.sbs-cal-period');
        const prev = root.querySelector('.sbs-cal-prev');
        const next = root.querySelector('.sbs-cal-next');
        const today = root.querySelector('.sbs-cal-today');
        let selected, refreshId = 0, booking = false;

        function updateReminder() {
            const checkbox = form.elements.reminder_opt_in;
            const email = form.elements.reminder_email;
            const available = selected && selected.start * 1000 > Date.now() + Number(root.dataset.reminderHours) * 3600000;
            checkbox.disabled = !available;
            if (!available) checkbox.checked = false;
            form.querySelector('.sbs-cal-reminder-choice').hidden = !available;
            form.querySelector('.sbs-cal-reminder-unavailable').hidden = !selected || Boolean(available);
            const requested = Boolean(available && checkbox.checked);
            email.disabled = !requested;
            email.required = requested;
            form.querySelector('.sbs-cal-reminder-email').hidden = !requested;
            if (!requested) email.value = '';
        }

        function updateContact() {
            const type = form.elements.appointment_type.value;
            const whatsapp = type === 'wa_voice' || type === 'wa_video';
            const consent = form.elements.whatsapp_consent;
            form.querySelector('.sbs-cal-whatsapp-consent').hidden = !whatsapp;
            consent.disabled = !whatsapp;
            consent.required = whatsapp;
            if (!whatsapp) consent.checked = false;
            const field = form.querySelector('.sbs-cal-contact');
            const contact = form.elements.contact;
            field.hidden = !type;
            contact.disabled = !type;
            contact.required = Boolean(type);
            contact.type = type === 'video' ? 'email' : 'tel';
            contact.autocomplete = contact.type;
            field.querySelector('span').textContent = type === 'video' ? t("E-Mail-Adresse") : whatsapp ? t("WhatsApp-Nummer mit Ländervorwahl") : t("Telefonnummer");
            form.querySelector('.sbs-cal-onsite').hidden = type !== 'onsite';
            updateReminder();
            form.querySelector('[type="submit"]').textContent = type === 'onsite' && root.dataset.onsiteFixed !== '1' ? t("Vor-Ort-Termin anfragen") : t("Termin verbindlich buchen");
        }

        function clearSelection() {
            selected = null;
            if (form) {
                form.hidden = true;
                form.reset();
                updateContact();
            }
        }

        function choose(slot, dateValue) {
            if (booking || !form) return;
            clearSelection();
            const length = Number(duration.value);
            const label = format(toDate(dateValue), {dateStyle: 'medium'}) + ', ' + slot.time + ' (' + length + ' ' + t('Minuten') + ')';
            const widget = document.querySelector('.sbs-ba-shell[data-calendar-chat="1"]');
            if (widget && widget.dataset.staffMode !== 'human'
                && (widget.dataset.calendarDurations === '1' || [30, 60].includes(length))
                && (widget.dataset.calendarFilters === '1' || (!department.value && !employee.value))) {
                const handoff = new CustomEvent('sbs:calendar-slot', {
                    cancelable: true, detail: {start: slot.start, duration: length, label, department: department.value, employee: employee.value}
                });
                if (!widget.dispatchEvent(handoff)) {
                    status.textContent = t("Der gewählte Termin wurde an den Business Assistant übergeben.");
                    return;
                }
            }
            const bytes = crypto.getRandomValues(new Uint8Array(16));
            bytes[6] = (bytes[6] & 15) | 64;
            bytes[8] = (bytes[8] & 63) | 128;
            const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
            const offer = hex.replace(/^(........)(....)(....)(....)(............)$/, '$1-$2-$3-$4-$5');
            selected = {start: slot.start, duration: length, offer, department: department.value, employee: employee.value};
            updateContact();
            form.querySelector('.sbs-cal-selected').textContent = label;
            form.hidden = false;
            form.elements.visitor.focus();
        }

        function bounds() {
            const focus = toDate(date.value);
            if (view.value === 'week') {
                const start = offset(focus, -weekday(focus));
                return [start, offset(start, 6)];
            }
            if (view.value === 'month') {
                const start = new Date(focus);
                start.setUTCDate(1);
                const end = new Date(start);
                end.setUTCMonth(end.getUTCMonth() + 1, 0);
                return [start, end];
            }
            return [focus, focus];
        }

        function move(direction) {
            if (booking) return;
            const [first, last] = bounds();
            const target = iso(direction < 0 ? offset(first, -1) : offset(last, 1));
            date.value = target < date.min ? date.min : target > date.max ? date.max : target;
            refresh();
        }

        function openDay(key) {
            if (booking) return;
            date.value = key;
            view.value = 'day';
            refresh();
        }

        function render(first, last, data) {
            const monthly = view.value === 'month';
            const weekly = view.value === 'week';
            const grid = document.createElement('div');
            grid.className = 'sbs-cal-grid sbs-cal-' + view.value;
            if (monthly) {
                [t("Mo"), t("Di"), t("Mi"), t("Do"), t("Fr"), t("Sa"), t("So")].forEach(name => {
                    const header = document.createElement('strong');
                    header.textContent = name;
                    grid.appendChild(header);
                });
                for (let i = 0; i < weekday(first); i++) grid.appendChild(document.createElement('div'));
            }
            const weekend = document.createElement('div');
            weekend.className = 'sbs-cal-weekend';
            for (let day = first; day <= last; day = offset(day, 1)) {
                const key = iso(day);
                const holiday = (data._holidays || {})[key] || '';
                const entries = holiday ? [] : (data[key] || []);
                const inRange = key >= date.min && key <= date.max;
                const cell = document.createElement(monthly && inRange ? 'button' : 'div');
                cell.className = 'sbs-cal-cell';
                if (key === date.min) cell.classList.add('sbs-cal-current');
                if (monthly && inRange) {
                    cell.type = 'button';
                    cell.addEventListener('click', () => openDay(key));
                }
                const title = document.createElement('strong');
                title.textContent = monthly ? String(day.getUTCDate()) : format(day, {weekday: 'short', day: 'numeric', month: 'numeric'});
                cell.appendChild(title);
                if (holiday) {
                    cell.classList.add('sbs-cal-holiday');
                    const label = document.createElement('span');
                    label.className = 'sbs-cal-holiday-label';
                    label.textContent = holiday + t(" · Keine Buchung möglich");
                    cell.appendChild(label);
                } else if (monthly) {
                    const free = entries.filter(slot => slot.free).length;
                    const summary = document.createElement('span');
                    summary.textContent = free ? free + t(" frei") : entries.length ? t("Belegt") : '–';
                    cell.classList.add(free ? 'sbs-cal-available' : entries.length ? 'sbs-cal-full' : 'sbs-cal-empty');
                    cell.appendChild(summary);
                    cell.setAttribute('aria-label', format(day, {dateStyle: 'full'}) + ', ' + (entries.length ? summary.textContent : t("keine Zeitfenster")));
                } else {
                    entries.forEach(slot => {
                        const item = document.createElement(slot.free && form ? 'button' : 'span');
                        item.className = slot.free ? 'sbs-cal-free' : 'sbs-cal-busy';
                        item.textContent = slot.time + (slot.free ? t(" · Frei") : t(" · Belegt"));
                        if (slot.free && form) {
                            item.type = 'button';
                            item.addEventListener('click', () => choose(slot, key));
                        }
                        cell.appendChild(item);
                    });
                    if (!entries.length) {
                        const empty = document.createElement('span');
                        empty.textContent = weekly ? '–' : t("Keine Zeitfenster");
                        cell.appendChild(empty);
                    }
                }
                if (weekly && weekday(day) >= 5) weekend.appendChild(cell);
                else grid.appendChild(cell);
            }
            if (weekly) grid.appendChild(weekend);
            slots.appendChild(grid);
        }

        async function refresh(message) {
            clearSelection();
            slots.replaceChildren();
            const id = ++refreshId;
            status.textContent = message || t("Verfügbarkeit wird geladen …");
            if (!date.value || !date.checkValidity()) {
                status.textContent = t("Bitte wählen Sie ein Datum im verfügbaren Zeitraum.");
                return;
            }
            const [first, last] = bounds();
            prev.disabled = iso(first) <= date.min;
            next.disabled = iso(last) >= date.max;
            period.textContent = view.value === 'month'
                ? format(first, {month: 'long', year: 'numeric'})
                : view.value === 'week'
                    ? format(first, {dateStyle: 'medium'}) + ' – ' + format(last, {dateStyle: 'medium'})
                    : format(first, {dateStyle: 'full'});
            const queryStart = iso(first) < date.min ? date.min : iso(first);
            const url = new URL(root.dataset.slots, document.baseURI);
            url.searchParams.set('date', queryStart);
            url.searchParams.set('days', (last - toDate(queryStart)) / dayMs + 1);
            url.searchParams.set('duration', duration.value);
            url.searchParams.set('department', department.value);
            url.searchParams.set('employee', employee.value);
            try {
                const response = await fetch(url, {cache: 'no-store'});
                const data = await response.json();
                if (id !== refreshId) return;
                if (!response.ok) throw new Error(data.message);
                status.textContent = message || '';
                render(first, last, data);
            } catch (_) {
                if (id === refreshId) status.textContent = t("Die Verfügbarkeit konnte nicht geladen werden.");
            }
        }

        date.addEventListener('change', () => refresh());
        duration.addEventListener('change', () => refresh());
        department.addEventListener('change', () => {
            employee.value = '';
            employee.replaceChildren(employee.options[0], ...employees.filter(option =>
                !department.value || option.dataset.departments.split(' ').includes(department.value)));
            refresh();
        });
        employee.addEventListener('change', () => refresh());
        view.addEventListener('change', () => refresh());
        prev.addEventListener('click', () => move(-1));
        next.addEventListener('click', () => move(1));
        today.addEventListener('click', () => {
            if (booking) return;
            date.value = date.min;
            refresh();
        });
        if (form) {
            form.elements.reminder_opt_in.addEventListener('change', () => {
                updateReminder();
                if (form.elements.reminder_opt_in.checked && form.elements.appointment_type.value === 'video') {
                    form.elements.reminder_email.value = form.elements.contact.value;
                }
            });
            form.elements.appointment_type.addEventListener('change', () => {
                form.elements.contact.value = '';
                form.elements.whatsapp_consent.checked = false;
                updateContact();
            });
            form.querySelector('.sbs-cal-cancel').addEventListener('click', clearSelection);
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!selected || booking) return;
                booking = true;
                const controls = [date, duration, department, employee, view, today, ...form.elements];
                const body = {...selected, name: form.elements.visitor.value, reason: form.elements.reason.value, appointment_type: form.elements.appointment_type.value, contact: form.elements.contact.value, whatsapp_consent: form.elements.whatsapp_consent.checked, reminder_opt_in: form.elements.reminder_opt_in.checked, reminder_email: form.elements.reminder_email.value, reminder_hours: Number(root.dataset.reminderHours)};
                controls.forEach(control => { control.disabled = true; });
                try {
                    const response = await fetch(root.dataset.book, {
                        method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)
                    });
                    const result = await response.json();
                    if (response.ok || response.status === 409) await refresh(result.message);
                    else status.textContent = result.message || t("Die Buchung konnte nicht bestätigt werden.");
                } catch (_) {
                    status.textContent = t("Die Buchung konnte nicht bestätigt werden. Bitte versuchen Sie es erneut.");
                } finally {
                    booking = false;
                    controls.forEach(control => { control.disabled = false; });
                    updateContact();
                }
            });
        }
        refresh();
    }

    function start() { document.querySelectorAll('.sbs-kalender[data-calendar-source="standalone"]').forEach(init); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
