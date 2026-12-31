/* A schedule, as a few sentences added one at a time: every row is in the page, the ones not used are
   hidden. Below each one, what comes of it: at what times, how many copies stay, how far back one can go.
   Only what is seen changes here; the server checks and saves. */
(function () {
    'use strict';

    /** Hours between two copies, and in a unit of time. The same as App\Support\RuleSchedule and Retention. */
    var EVERY = { hourly: 1, '6h': 6, '12h': 12, daily: 24, weekly: 168 };
    var UNITS = { hours: 1, days: 24, weeks: 168, months: 720 };

    function clock(minutes) {
        minutes = ((minutes % 1440) + 1440) % 1440;

        return String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
    }

    function minutesOf(time) { return parseInt(time.slice(0, 2), 10) * 60 + parseInt(time.slice(3, 5), 10); }

    function and(list) { return list.length < 2 ? list.join('') : list.slice(0, -1).join(', ') + ' and ' + list[list.length - 1]; }

    /** At what times of the day, when the row does not say it by itself. */
    function times(rule) {
        if (rule.every === 'hourly') {
            return 'At ' + [0, 60, 120].map(function (hour) { return clock(hour + rule.minute); }).join(', ') + ' and so on, 24 times a day. ';
        }
        if (rule.every !== '6h' && rule.every !== '12h') return '';
        var step = EVERY[rule.every] * 60;
        var list = [];
        for (var at = minutesOf(rule.at) % step; at < 1440; at += step) list.push(clock(at));

        return 'At ' + and(list) + '. ';
    }

    function number(input) {
        var value = parseInt(input.value, 10);

        return value >= parseInt(input.min, 10) && value <= parseInt(input.max, 10) ? value : null;
    }

    document.querySelectorAll('[data-schedule]').forEach(function (form) {
        var list = form.querySelector('.rules');
        if (!list) return;
        var rows = Array.from(list.querySelectorAll('[data-rule]'));
        var suggested = JSON.parse(list.getAttribute('data-suggested'));
        var thing = list.getAttribute('data-thing');
        var things = list.getAttribute('data-things');
        var destination = form.querySelector('#plan-connection');
        var keepLocal = form.querySelector('[type=checkbox][name=keep_local]');
        var enabled = form.querySelector('[type=checkbox][name=enabled]');
        var add = form.querySelector('[data-add-rule]');
        var total = form.querySelector('[data-total]');
        var remoteOnly = form.querySelector('[data-remote-only]');
        var status = form.querySelector('[data-plan-status]');

        function every(row) { return row.querySelector('[data-every]'); }
        function time(row) { return row.querySelector('.rule-time input'); }
        function minute(row) { return row.querySelector('.rule-minute input'); }
        function keep(row) { return row.querySelector('.rule-keep input'); }
        function unit(row) { return row.querySelector('.rule-keep select'); }

        function many(count) { return count.toLocaleString('en') + ' ' + (count === 1 ? thing : things); }

        function elsewhere() { return !!destination && destination.value !== '' && !!keepLocal && !keepLocal.checked; }

        /** A time to keep that suits the frequency, until somebody types another. */
        function suggest(row) {
            var choice = suggested[every(row).value];
            if (!choice || row.hasAttribute('data-chosen')) return;
            keep(row).value = choice[0];
            unit(row).value = choice[1];
        }

        /** What comes of a row; how many copies it keeps, or null if it is not complete. */
        function say(row) {
            var node = row.querySelector('[data-says]');
            var rule = { every: every(row).value, at: time(row).value, minute: number(minute(row)) };
            var amount = number(keep(row));
            var complete = EVERY[rule.every] && amount > 0 && (rule.every === 'hourly' ? rule.minute !== null : rule.at !== '');
            node.hidden = !complete;
            if (!complete) return null;

            var hours = amount * UNITS[unit(row).value];
            var count = Math.floor(hours / EVERY[rule.every]);
            var word = amount + ' ' + (amount === 1 ? unit(row).value.slice(0, -1) : unit(row).value);
            node.classList.toggle('is-short', count === 0 && !elsewhere());
            // Copies that go elsewhere and do not stay here: this time is not how far back one can go.
            node.textContent = times(rule) + (elsewhere() ? '' : count === 0
                ? 'Careful: a ' + thing + ' goes after ' + word + ', before the next one comes. Between the two there is none to go back to.'
                : 'You can go back ' + word + ', with about ' + many(count) + ' kept.');

            return count;
        }

        function update() {
            var remote = !!destination && destination.value !== '';
            form.querySelectorAll('[data-remote-options]').forEach(function (field) { field.hidden = !remote; });
            if (remoteOnly) remoteOnly.hidden = !elsewhere();
            form.querySelectorAll('[data-when-enabled]').forEach(function (part) { part.hidden = !!enabled && !enabled.checked; });

            var active = rows.filter(function (row) { return !row.hidden; });
            var counts = active.map(function (row) {
                // What the frequency does not need is not sent, nor checked.
                time(row).disabled = every(row).value === 'hourly';
                minute(row).disabled = every(row).value !== 'hourly';
                row.querySelector('[data-remove-rule]').hidden = active.length === 1;

                return say(row);
            }).filter(function (count) { return count !== null; });
            add.hidden = active.length === rows.length;
            total.hidden = counts.length < 2 || elsewhere();
            if (!total.hidden) {
                total.textContent = 'In all, up to ' + many(counts.reduce(function (sum, count) { return sum + count; }, 0))
                    + ' kept: when two fall together one is made, and stays for the longer time.';
            }
            local(active.find(function (row) { return !time(row).disabled; }));
            if (!status) return;

            var said = counts.length === 0 ? 'Say when, and for how long.' : counts.length + (counts.length === 1 ? ' frequency' : ' frequencies');
            if (counts.length && destination) {
                said += ', ' + (remote ? 'sent to ' + destination.selectedOptions[0].textContent.split(' — ')[0] : 'on this server only');
                if (remote && keepLocal && keepLocal.checked) said += ' and kept here';
            }
            status.textContent = !enabled || enabled.checked ? said : status.getAttribute('data-off');
        }

        /** The hour of whoever reads, when the server lives by another one. */
        function local(row) {
            var node = form.querySelector('[data-local]');
            var away = -new Date().getTimezoneOffset() - parseInt(list.getAttribute('data-offset'), 10);
            node.textContent = away !== 0 && row && time(row).value ? ': ' + time(row).value + ' is ' + clock(minutesOf(time(row).value) + away) + ' where you are' : '';
        }

        rows.forEach(function (row, index) {
            row.hidden = index > 0 && !every(row).value;
            // "Never" is how a row is left out without this script: with it, there is Remove.
            var never = every(row).querySelector('option[value=""]');
            if (index > 0 || every(row).value) { never.hidden = true; never.disabled = true; }
            row.querySelector('[data-remove-rule]').addEventListener('click', function () {
                every(row).value = '';
                time(row).value = '04:00';
                minute(row).value = '0';
                row.hidden = true;
                update();
                add.focus();
            });
            every(row).addEventListener('change', function () {
                // Out of sight, a wrong minute would stop the form without a word.
                if (number(minute(row)) === null) minute(row).value = '0';
                suggest(row);
            });
            row.querySelector('.rule-keep').addEventListener('input', function () { row.setAttribute('data-chosen', ''); });
        });
        add.addEventListener('click', function () {
            var used = rows.map(function (row) { return row.hidden ? '' : every(row).value; });
            var row = rows.find(function (item) { return item.hidden; });
            // The one that goes best with the others: every day for some days, every week for some months.
            every(row).value = ['weekly', 'daily', '12h', '6h', 'hourly'].find(function (value) { return used.indexOf(value) === -1; }) || 'daily';
            row.removeAttribute('data-chosen');
            row.hidden = false;
            // After the others in the page too, whichever place was free.
            list.appendChild(row);
            suggest(row);
            update();
            every(row).focus();
        });
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        update();
    });
})();
