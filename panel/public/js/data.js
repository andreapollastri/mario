/* Mario panel — databases: lists, rows, SQL, diagram, uploads, tasks. No dependencies, no build step. */
(function () {
    'use strict';

    var doc = document;
    var Mario = window.Mario;

    function all(selector, scope) { return Array.prototype.slice.call((scope || doc).querySelectorAll(selector)); }
    function on(type, selector, handler) {
        doc.addEventListener(type, function (event) {
            var target = event.target.closest ? event.target.closest(selector) : null;
            if (target) handler(target, event);
        });
    }

    // --- Small things ------------------------------------------------------------
    on('change', '[data-submit-on-change]', function (field) { field.form.requestSubmit(); });

    // Add a line to a textarea: the address you are at.
    on('click', '[data-append-to]', function (button) {
        var area = doc.querySelector(button.getAttribute('data-append-to'));
        var line = button.getAttribute('data-append');
        if (!area || area.value.indexOf(line.split(/\s/)[0]) !== -1) return;
        area.value = area.value.replace(/\s*$/, '') + (area.value.trim() ? '\n' : '') + line + '\n';
        area.focus();
    });

    // The name of one thing proposes the name of another, until somebody types there.
    all('[data-suggest]').forEach(function (source) {
        var target = doc.querySelector(source.getAttribute('data-suggest'));
        if (!target) return;
        var touched = target.value !== '' && source.tagName === 'INPUT';
        target.addEventListener('input', function () { touched = true; });
        source.addEventListener(source.tagName === 'SELECT' ? 'change' : 'input', function () {
            if (touched) return;
            var name = source.value.toLowerCase().replace(/[^a-z0-9_-]+/g, '_');
            var max = target.maxLength > 0 ? target.maxLength : 63;
            target.value = name.slice(0, max);
        });
    });

    // A side list that a search box filters.
    all('[data-filter-list]').forEach(function (input) {
        var list = doc.querySelector(input.getAttribute('data-filter-list'));
        input.addEventListener('input', function () {
            var needle = input.value.trim().toLowerCase();
            all(':scope > a, :scope > details', list).forEach(function (item) {
                var text = (item.getAttribute('data-filter-value') || item.textContent).toLowerCase();
                item.hidden = needle !== '' && text.indexOf(needle) === -1;
            });
        });
        input.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            var first = all(':scope > a:not([hidden])', list)[0];
            if (first) first.click();
        });
        var active = list && list.querySelector('.is-active');
        if (active) list.scrollTop = active.offsetTop - list.offsetTop - list.clientHeight / 2;
    });

    // --- Tasks: what is running moves by itself -----------------------------------
    (function () {
        if (!doc.querySelector('[data-task]')) return;
        var wait = 1500;

        function poll() {
            var nodes = all('[data-task]');
            if (!nodes.length) return;
            var ids = nodes.map(function (node) { return node.getAttribute('data-task'); });
            var log = nodes.some(function (node) { return node.hasAttribute('data-with-log'); });

            Mario.request('/tasks/status?ids=' + ids.join(',') + (log ? '&log=1' : '')).then(function (data) {
                var reload = false;
                data.tasks.forEach(function (task) {
                    all('[data-task="' + task.id + '"]').forEach(function (node) {
                        if (!task.active && node.hasAttribute('data-reload')) { reload = true; return; }
                        paint(node, task);
                    });
                });
                if (reload) { window.location.reload(); return; }
                wait = Math.min(5000, wait + 250);
                setTimeout(poll, wait);
            }).catch(function () { wait = Math.min(15000, wait * 2); setTimeout(poll, wait); });
        }

        function text(node, selector, value) {
            var target = node.querySelector(selector);
            if (target && value !== null && value !== undefined) target.textContent = value;
        }

        function paint(node, task) {
            text(node, '[data-task-step]', task.active ? task.step : task.message);
            text(node, '[data-task-bytes]', task.progress);
            text(node, '[data-task-percent]', task.percent === null ? '' : task.percent + '%');
            text(node, '[data-task-badge] > span:last-child', task.label);
            var fill = node.querySelector('[data-task-fill]');
            if (fill) {
                fill.parentNode.classList.toggle('is-indeterminate', task.percent === null);
                fill.style.width = (task.percent === null ? 35 : task.percent) + '%';
            }
            var badge = node.querySelector('[data-task-badge]');
            if (badge && !task.active) {
                badge.className = 'badge ' + ({ completed: 'badge-ok', failed: 'badge-err' }[task.status] || 'badge-muted');
                var spinner = badge.querySelector('.spinner');
                if (spinner) spinner.remove();
                node.removeAttribute('data-task');
            }
            if (task.log) {
                var log = doc.querySelector('[data-task-log]');
                if (log) {
                    var end = log.scrollTop + log.clientHeight >= log.scrollHeight - 8;
                    log.textContent = task.log.join('\n');
                    if (end) log.scrollTop = log.scrollHeight;
                }
            }
        }

        setTimeout(poll, wait);
    })();

    // --- Uploads: a dump goes in pieces, so its size is not a problem --------------
    all('form[data-upload]').forEach(function (form) {
        var PIECE = 16 * 1024 * 1024;
        var busy = false;
        var error = form.querySelector('[data-upload-error]');
        var progress = form.querySelector('[data-upload-progress]');
        var fill = form.querySelector('[data-upload-fill]');
        var label = form.querySelector('[data-upload-text]');
        var button = form.querySelector('[type="submit"]');
        var cancel = form.querySelector('[data-dialog-close]');
        var dialog = form.closest('dialog');
        var typed = form.querySelector('[data-upload-confirm]');
        var request = null;
        // The upload going on: a retry left behind by one that was closed does nothing.
        var current = null;

        // What replaces something asks for its name first.
        function ready() { button.disabled = busy || (!!typed && typed.value.trim() !== typed.getAttribute('data-upload-confirm')); }
        if (typed) typed.addEventListener('input', ready);
        ready();

        function size(bytes) {
            var units = ['B', 'KB', 'MB', 'GB', 'TB'];
            var i = 0;
            while (bytes >= 1024 && i < units.length - 1) { bytes /= 1024; i++; }

            return (i ? bytes.toFixed(1) : bytes) + ' ' + units[i];
        }
        function uuid() {
            if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
            var b = crypto.getRandomValues(new Uint8Array(16));
            b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
            var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');

            return [h.slice(0, 8), h.slice(8, 12), h.slice(12, 16), h.slice(16, 20), h.slice(20)].join('-');
        }
        function stop() {
            busy = false;
            request = current = null;
            window.onbeforeunload = null;
            if (dialog) dialog.removeAttribute('data-busy');
            if (cancel) cancel.disabled = false;
            progress.hidden = true;
            ready();
        }
        function fail(message) {
            stop();
            error.hidden = false;
            error.textContent = message;
        }
        // Closed half way, nothing arrives and nothing changes. Only its button does it: not a click
        // outside, not Esc.
        if (dialog) {
            dialog.addEventListener('cancel', function (event) { if (busy) event.preventDefault(); });
            dialog.addEventListener('close', function () {
                if (!busy) return;
                if (request) request.abort();
                stop();
            });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var file = form.querySelector('[type="file"]').files[0];
            if (!file || busy) return;
            error.hidden = true;
            if (!/\.(sql|gz|zip)$/i.test(file.name)) return fail('Pick a .sql, .sql.gz or .zip file.');
            if (file.size > parseInt(form.getAttribute('data-max'), 10)) return fail('That file is too large: ' + size(file.size) + '.');
            busy = true;
            ready();
            if (dialog) dialog.setAttribute('data-busy', '');
            progress.hidden = false;
            var id = current = uuid();
            var tries = 0;

            function send(offset) {
                if (current !== id) return;
                var body = new FormData();
                body.append('upload', id);
                body.append('offset', offset);
                body.append('total', file.size);
                body.append('name', file.name);
                if (typed) body.append(typed.name, typed.value.trim());
                body.append('piece', file.slice(offset, offset + PIECE), 'piece');
                request = new XMLHttpRequest();
                request.open('POST', form.action);
                request.setRequestHeader('Accept', 'application/json');
                request.setRequestHeader('X-CSRF-TOKEN', Mario.csrf);
                request.upload.onprogress = function (e) { show(Math.min(file.size, offset + e.loaded)); };
                request.onerror = function () { again(offset, 'The connection dropped.'); };
                request.onload = function () {
                    var data = {};
                    try { data = JSON.parse(this.responseText); } catch (e) { /* not JSON */ }
                    if (this.status >= 500 || this.status === 429) return again(offset, Mario.errorMessage(this.status, data));
                    if (this.status >= 400) return fail(Mario.errorMessage(this.status, data));
                    tries = 0;
                    if (data.url) { window.onbeforeunload = null; window.location.href = data.url; return; }
                    send(data.received);
                };
                request.send(body);
            }
            function again(offset, message) {
                if (++tries > 5) return fail(message + ' Try again.');
                if (cancel) cancel.disabled = false;
                label.textContent = message + ' Trying again…';
                setTimeout(function () { send(offset); }, 1500 * tries);
            }
            function show(sent) {
                fill.style.width = (sent / file.size * 100) + '%';
                // All of it has left: from here on it is the server's, and its task can be stopped from its page.
                if (cancel) cancel.disabled = sent >= file.size;
                label.textContent = sent >= file.size ? 'Checking the file…' : size(sent) + ' of ' + size(file.size);
            }
            window.onbeforeunload = function () { return busy ? 'The upload is not finished.' : undefined; };
            show(0);
            send(0);
        });
    });

    // The page of a copy: the form goes to the database picked.
    all('[data-restore-target]').forEach(function (select) {
        select.addEventListener('change', function () {
            var form = select.form;
            form.action = form.getAttribute('data-action').replace('__name__', encodeURIComponent(select.value));
            var confirm = form.querySelector('[name="confirm"]');
            confirm.value = '';
            confirm.placeholder = select.value;
        });
    });

    // The provider of a connection: its note and its examples.
    all('[data-provider]').forEach(function (select) {
        select.addEventListener('change', function () {
            var option = select.selectedOptions[0];
            var note = select.form.querySelector('[data-provider-note]');
            if (note) { note.textContent = option.getAttribute('data-note'); note.parentNode.hidden = !note.textContent; }
            var endpoint = select.form.querySelector('[data-provider-endpoint]');
            if (endpoint) endpoint.placeholder = option.getAttribute('data-endpoint') || 'Empty for Amazon';
            var region = select.form.querySelector('[data-provider-region]');
            if (region) region.placeholder = option.getAttribute('data-region') || '';
        });
    });

    // --- Rows: filters, selection, the form of a row -------------------------------
    var filterCount = 100;
    on('click', '[data-add-filter]', function (button) {
        var form = button.closest('form');
        var holder = doc.createElement('div');
        holder.innerHTML = form.querySelector('[data-filter-template]').innerHTML.replace(/__i__/g, filterCount++);
        var filter = holder.firstElementChild;
        form.querySelector('[data-filters]').appendChild(filter);
        var apply = form.querySelector('[data-filter-apply]');
        if (apply) apply.hidden = false;
        filter.querySelector('select').focus();
    });
    on('click', '[data-remove-filter]', function (button) {
        var form = button.closest('form');
        button.closest('[data-filter]').remove();
        form.requestSubmit();
    });
    on('change', '[data-filter-operator]', function (select) {
        select.parentNode.querySelector('input').hidden = select.value === 'null' || select.value === 'filled';
    });
    // An empty search leaves a clean address.
    on('submit', '[data-grid-filter]', function (form) {
        all('input[name="q"]', form).forEach(function (input) { if (input.value === '') input.disabled = true; });
    });

    all('[data-select-form]').forEach(function (form) {
        var bar = form.querySelector('[data-select-bar]');
        var toggle = form.querySelector('[data-select-all]');
        if (!bar || !toggle) return;
        var boxes = all('input[name="keys[]"]', form);
        var last = null;

        function update() {
            var picked = boxes.filter(function (box) { return box.checked; }).length;
            bar.hidden = picked === 0;
            bar.querySelector('[data-select-count]').textContent = picked + (picked === 1 ? ' row selected' : ' rows selected');
            toggle.checked = picked === boxes.length;
            toggle.indeterminate = picked > 0 && picked < boxes.length;
            boxes.forEach(function (box) { box.closest('tr').classList.toggle('is-selected', box.checked); });
        }
        toggle.addEventListener('change', function () { boxes.forEach(function (box) { box.checked = toggle.checked; }); update(); });
        boxes.forEach(function (box, index) {
            box.addEventListener('click', function (event) {
                if (event.shiftKey && last !== null) {
                    for (var i = Math.min(last, index); i <= Math.max(last, index); i++) boxes[i].checked = box.checked;
                }
                last = index;
                update();
            });
        });
        update();
    });

    // Typing in a field takes its NULL away; a function takes the place of what is typed.
    all('[data-null-field]').forEach(function (row) {
        var nothing = row.querySelector('[data-null]');
        var fn = row.querySelector('[data-function]');
        var fields = all('.row-input > input:not([type="hidden"]), .row-input > textarea, .row-input > select, .row-input > .pick input', row);

        function dim() { row.classList.toggle('is-null', !!(nothing && nothing.checked) || !!(fn && fn.value)); }
        fields.forEach(function (field) {
            field.addEventListener('input', function () {
                if (nothing) nothing.checked = false;
                if (fn) fn.value = '';
                dim();
            });
        });
        if (nothing) nothing.addEventListener('change', dim);
        if (fn) fn.addEventListener('change', function () { if (fn.value && nothing) nothing.checked = false; dim(); });
        dim();
    });

    on('click', '[data-add-column]', function (button) {
        var body = button.closest('form').querySelector('[data-column-rows] tbody');
        var row = body.rows[body.rows.length - 1].cloneNode(true);
        all('input', row).forEach(function (input) {
            input.name = input.name.replace(/\[\d+\]/, '[' + body.rows.length + ']');
            if (input.type === 'checkbox') input.checked = false;
            else if (/\[name\]$/.test(input.name)) input.value = '';
        });
        body.appendChild(row);
        row.querySelector('input').focus();
    });

    // An index keeps the order its columns were ticked in.
    all('[data-ordered-pick]').forEach(function (pick) {
        pick.addEventListener('change', function (event) {
            var label = event.target.closest('label');
            var ticked = all('label', pick).filter(function (other) { return other !== label && other.querySelector('input').checked; });
            if (event.target.checked) {
                if (ticked.length) ticked[ticked.length - 1].after(label); else pick.prepend(label);
            }
        });
    });

    // --- SQL -----------------------------------------------------------------------
    all('[data-sql]').forEach(function (area) {
        var form = area.form;
        var outline = {};
        try { outline = JSON.parse(area.getAttribute('data-words')) || {}; } catch (e) { /* no words */ }
        var KEYWORDS = 'SELECT FROM WHERE JOIN LEFT INNER ON GROUP BY ORDER HAVING LIMIT OFFSET INSERT INTO VALUES UPDATE SET DELETE CREATE TABLE ALTER DROP INDEX DISTINCT COUNT SUM AVG MIN MAX BETWEEN LIKE IN IS NOT NULL AND OR AS DESC ASC CASE WHEN THEN ELSE END UNION ALL EXISTS EXPLAIN SHOW DESCRIBE'.split(' ');
        var box = doc.createElement('ul');
        box.className = 'sql-hints';
        box.hidden = true;
        form.querySelector('.sql-bar').before(box);
        var hints = [];
        var index = 0;

        // Execute the editing command, so Ctrl+Z undoes what a click put in.
        function insert(text, start, end) {
            area.focus();
            area.setSelectionRange(start, end);
            if (!doc.execCommand('insertText', false, text)) area.setRangeText(text, start, end, 'end');
        }
        function quote(name) { return /^[A-Za-z_][A-Za-z0-9_]*$/.test(name) ? name : '`' + name.replace(/`/g, '``') + '`'; }

        on('click', '[data-insert]', function (button, event) {
            event.preventDefault();
            insert(quote(button.getAttribute('data-insert')) + ' ', area.selectionStart, area.selectionEnd);
        });

        function word() {
            var before = area.value.slice(0, area.selectionStart);
            var match = /([A-Za-z_][\w$]*)\.([\w$]*)$/.exec(before) || /()([A-Za-z_][\w$]*)$/.exec(before);

            return match ? { of: match[1], text: match[2], start: area.selectionStart - match[2].length } : null;
        }
        function suggest() {
            var at = word();
            hints = [];
            if (at && (at.of || at.text.length > 1)) {
                var pool;
                if (at.of) {
                    // users.  or  u.  where the query says "users u" or "users AS u"
                    var table = outline[at.of] ? at.of : (new RegExp('([\\w$]+)`?\\s+(?:AS\\s+)?`?' + at.of + '\\b', 'i').exec(area.value) || [])[1];
                    pool = outline[table] || [];
                } else {
                    pool = Object.keys(outline);
                    Object.keys(outline).forEach(function (table) { if (area.value.indexOf(table) !== -1) pool = pool.concat(outline[table]); });
                    pool = pool.concat(KEYWORDS);
                }
                var seen = {};
                var needle = at.text.toLowerCase();
                pool.forEach(function (name) {
                    var low = name.toLowerCase();
                    if (hints.length < 8 && !seen[low] && low !== needle && low.indexOf(needle) === 0) { seen[low] = 1; hints.push(name); }
                });
            }
            index = 0;
            paint();
        }
        function paint() {
            box.hidden = hints.length === 0;
            box.textContent = '';
            hints.forEach(function (name, i) {
                var item = doc.createElement('li');
                item.textContent = name;
                item.className = i === index ? 'is-active' : '';
                item.addEventListener('mousedown', function (event) { event.preventDefault(); take(i); });
                box.appendChild(item);
            });
        }
        function take(i) {
            var at = word();
            var name = hints[i];
            hints = [];
            paint();
            if (at) insert(KEYWORDS.indexOf(name) !== -1 ? name : quote(name), at.start, area.selectionStart);
            hints = [];
            paint();
        }

        area.addEventListener('input', suggest);
        area.addEventListener('blur', function () { hints = []; paint(); });
        area.addEventListener('keydown', function (event) {
            if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') { event.preventDefault(); form.requestSubmit(form.querySelector('[type="submit"]')); return; }
            if (hints.length) {
                if (event.key === 'ArrowDown') { event.preventDefault(); index = (index + 1) % hints.length; paint(); return; }
                if (event.key === 'ArrowUp') { event.preventDefault(); index = (index + hints.length - 1) % hints.length; paint(); return; }
                if (event.key === 'Tab') { event.preventDefault(); take(index); return; }
                if (event.key === 'Escape') { hints = []; paint(); }
            }
        });
        area.focus();
        area.setSelectionRange(area.value.length, area.value.length);

        on('submit', '[data-save-query]', function (save) { save.querySelector('[name="sql"]').value = area.value; });
    });

    // The rows of a result, as a spreadsheet pastes them.
    on('click', '[data-copy-table]', function (button) {
        var table = doc.querySelector(button.getAttribute('data-copy-table'));
        var text = all('tr', table).map(function (row) {
            return all('th, td', row).map(function (cell) {
                return cell.querySelector('.null') ? '' : cell.textContent.trim().replace(/[\t\n\r]+/g, ' ');
            }).join('\t');
        }).join('\n');
        Mario.copy(text, button);
    });

    // --- Diagram: zoom, drag, and one table's relations lit. It reads without scripts too. ---
    all('[data-erd]').forEach(function (root) {
        var wrap = root.querySelector('[data-erd-wrap]');
        var svg = root.querySelector('[data-erd-svg]');
        var tools = root.querySelector('[data-erd-tools]');
        var level = root.querySelector('[data-erd-level]');
        var width = svg.viewBox.baseVal.width;
        var height = svg.viewBox.baseVal.height;
        var zoom = 1;

        // Zoom about a point of the screen — the middle of the frame when none is given.
        function set(next, clientX, clientY) {
            var frame = wrap.getBoundingClientRect();
            var px = clientX === undefined ? wrap.clientWidth / 2 : clientX - frame.left;
            var py = clientY === undefined ? wrap.clientHeight / 2 : clientY - frame.top;
            var ux = (wrap.scrollLeft + px) / zoom;
            var uy = (wrap.scrollTop + py) / zoom;
            zoom = Math.min(2, Math.max(0.2, next));
            svg.style.width = (width * zoom) + 'px';
            svg.style.height = (height * zoom) + 'px';
            wrap.scrollLeft = ux * zoom - px;
            wrap.scrollTop = uy * zoom - py;
            level.textContent = Math.round(zoom * 100) + '%';
        }
        function fit() { return Math.min(1, wrap.clientWidth / width, (parseFloat(getComputedStyle(wrap).maxHeight) || window.innerHeight) / height); }

        tools.hidden = false;
        tools.addEventListener('click', function (event) {
            var save = event.target.closest('[data-erd-save]');
            if (save) return download(save.getAttribute('data-erd-save'));
            var button = event.target.closest('[data-erd-zoom]');
            if (!button) return;
            var action = button.getAttribute('data-erd-zoom');
            set(action === 'in' ? zoom * 1.25 : action === 'out' ? zoom / 1.25 : action === 'fit' ? fit() : 1);
        });

        // Ctrl or ⌘ with the wheel — and a pinch on a trackpad — zooms; the wheel alone scrolls.
        wrap.addEventListener('wheel', function (event) {
            if (!event.ctrlKey && !event.metaKey) return;
            event.preventDefault();
            set(zoom * Math.exp(-event.deltaY * 0.01), event.clientX, event.clientY);
        }, { passive: false });

        var drag = null;
        var moved = false;
        wrap.addEventListener('pointerdown', function (event) {
            if (event.pointerType !== 'mouse' || event.button !== 0) return;
            drag = { x: event.clientX, y: event.clientY, left: wrap.scrollLeft, top: wrap.scrollTop };
            moved = false;
        });
        window.addEventListener('pointermove', function (event) {
            if (!drag) return;
            var dx = event.clientX - drag.x;
            var dy = event.clientY - drag.y;
            if (!moved && Math.abs(dx) + Math.abs(dy) < 4) return;
            moved = true;
            wrap.classList.add('is-dragging');
            wrap.scrollLeft = drag.left - dx;
            wrap.scrollTop = drag.top - dy;
        });
        window.addEventListener('pointerup', function () { drag = null; wrap.classList.remove('is-dragging'); });
        wrap.addEventListener('dragstart', function (event) { event.preventDefault(); });
        // The click that ends a drag opens nothing and picks nothing.
        wrap.addEventListener('click', function (event) {
            if (!moved) return;
            moved = false;
            event.preventDefault();
            event.stopPropagation();
        }, true);

        var nodes = all('[data-table]', svg);
        var lines = all('[data-from]', svg);
        var pinned = null;
        function light(key) {
            var lit = {};
            if (key !== null) lit[key] = true;
            lines.forEach(function (line) {
                var from = line.getAttribute('data-from');
                var to = line.getAttribute('data-to');
                var hit = key !== null && (from === key || to === key);
                line.classList.toggle('is-on', hit);
                if (hit) { lit[from] = true; lit[to] = true; }
            });
            nodes.forEach(function (node) { node.classList.toggle('is-on', !!lit[node.getAttribute('data-table')]); });
            svg.classList.toggle('is-focus', key !== null);
        }
        nodes.forEach(function (node) {
            node.addEventListener('mouseenter', function () { if (pinned === null) light(node.getAttribute('data-table')); });
            node.addEventListener('mouseleave', function () { if (pinned === null) light(null); });
        });
        wrap.addEventListener('click', function (event) {
            if (event.target.closest('a')) return;
            var node = event.target.closest('[data-table]');
            var key = node ? node.getAttribute('data-table') : null;
            pinned = key === pinned ? null : key;
            light(pinned);
        });

        // The file stands alone: the colours of the page go in it.
        function download(name) {
            var copy = svg.cloneNode(true);
            var from = all('*', svg);
            all('*', copy).forEach(function (node, i) {
                var style = getComputedStyle(from[i]);
                ['fill', 'stroke', 'stroke-width', 'stroke-dasharray', 'font-family', 'font-size', 'font-weight'].forEach(function (key) { node.style.setProperty(key, style.getPropertyValue(key)); });
                if (node.tagName === 'a') node.removeAttribute('href');
            });
            copy.style.cssText = 'background:' + getComputedStyle(wrap).backgroundColor;
            copy.setAttribute('width', width);
            copy.setAttribute('height', height);
            var link = doc.createElement('a');
            link.href = URL.createObjectURL(new Blob([new XMLSerializer().serializeToString(copy)], { type: 'image/svg+xml' }));
            link.download = name;
            link.click();
            setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
        }

        // A diagram wider than the frame opens small enough to be seen whole, never too small to read.
        set(Math.max(0.6, Math.min(1, wrap.clientWidth / width)));
        wrap.scrollLeft = 0;
        wrap.scrollTop = 0;
    });
})();
