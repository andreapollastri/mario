/* A schedule, as a few rows added one at a time: every row is in the page, the ones not used are
   hidden. Only what is seen changes here; the server checks and saves. */
(function () {
    'use strict';

    document.querySelectorAll('[data-schedule]').forEach(function (form) {
        var rows = Array.from(form.querySelectorAll('.rules tbody tr'));
        if (!rows.length) return;
        var destination = form.querySelector('#plan-connection');
        var keep = form.querySelector('[type=checkbox][name=keep_local]');
        var enabled = form.querySelector('[type=checkbox][name=enabled]');
        var add = form.querySelector('[data-add-rule]');
        var remoteOnly = form.querySelector('[data-remote-only]');
        var status = form.querySelector('[data-plan-status]');

        function frequency(row) { return row.querySelector('select'); }

        function update() {
            var remote = !!destination && destination.value !== '';
            form.querySelectorAll('[data-remote-options]').forEach(function (field) { field.hidden = !remote; });
            if (remoteOnly) remoteOnly.hidden = !remote || !keep || keep.checked;
            form.querySelectorAll('[data-when-enabled]').forEach(function (part) { part.hidden = !!enabled && !enabled.checked; });

            var active = rows.filter(function (row) { return !row.hidden; });
            add.hidden = active.length === rows.length;
            active.forEach(function (row) {
                row.querySelector('[data-remove-rule]').hidden = active.length === 1;
                // Every hour there is only a minute to choose.
                row.classList.toggle('is-hourly', frequency(row).value === 'hourly');
            });
            form.querySelector('[data-hourly]').hidden = !active.some(function (row) { return frequency(row).value === 'hourly'; });
            if (!status) return;

            var count = active.filter(function (row) { return frequency(row).value; }).length;
            var said = count === 0 ? 'Choose at least one frequency.' : count + (count === 1 ? ' frequency' : ' frequencies');
            if (count && destination) {
                said += ', ' + (remote ? 'sent to ' + destination.selectedOptions[0].textContent.split(' — ')[0] : 'on this server only');
                if (remote && keep && keep.checked) said += ' and kept here';
            }
            status.textContent = !enabled || enabled.checked ? said : status.getAttribute('data-off');
        }

        rows.forEach(function (row, index) {
            row.hidden = index > 0 && !frequency(row).value;
            row.querySelector('[data-remove-rule]').addEventListener('click', function () {
                frequency(row).value = '';
                row.querySelector('input[type=number]').value = '';
                row.hidden = true;
                update();
                add.focus();
            });
        });
        add.addEventListener('click', function () {
            var row = rows.find(function (item) { return item.hidden; });
            row.hidden = false;
            if (!frequency(row).value) frequency(row).value = 'daily';
            update();
            frequency(row).focus();
        });
        form.addEventListener('change', update);
        update();
    });
})();
