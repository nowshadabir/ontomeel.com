/**
 * Supplier search + dropdown for product forms.
 *
 * IMPORTANT: identical copy in both projects:
 *   - pos-ontomeel/pos/assets/supplier-picker.js
 *   - ontomeel.com/admin/assets/supplier-picker.js
 *
 * Usage:
 *   const picker = SupplierPicker.attach({
 *       input:   document.getElementById('supplierName'),   // visible text box, name="supplier_name"
 *       hidden:  document.getElementById('supplierId'),     // hidden input, name="supplier_id"
 *       contact: document.getElementById('supplierContact'),// optional, filled from the supplier when empty
 *       listUrl: '...',  // GET  -> { success, suppliers: [{id, name, contact}] }
 *       addUrl:  '...',  // POST {name} -> { success, supplier: {id, name, contact} }
 *       lang:    'en' | 'bn'
 *   });
 *   picker.setValue(id, name);  // on edit
 *   picker.reset();             // on new
 *   picker.validate();          // before submit: null when OK, else a message
 */
(function (global) {
    'use strict';

    var TEXT = {
        en: {
            placeholder: 'Search supplier…',
            empty: 'No supplier found',
            add: '+ Add "{name}" as new supplier',
            adding: 'Adding…',
            loading: 'Loading suppliers…',
            pick: 'Pick the supplier from the list, or add it as a new supplier.',
            clear: 'Clear',
            linked: 'Linked supplier',
            oldName: 'Old name, not linked to the supplier list'
        },
        bn: {
            placeholder: 'সাপ্লায়ার খুঁজুন…',
            empty: 'কোনো সাপ্লায়ার পাওয়া যায়নি',
            add: '+ "{name}" নতুন সাপ্লায়ার হিসেবে যোগ করুন',
            adding: 'যোগ হচ্ছে…',
            loading: 'সাপ্লায়ার লোড হচ্ছে…',
            pick: 'তালিকা থেকে সাপ্লায়ার বাছাই করুন, অথবা নতুন সাপ্লায়ার হিসেবে যোগ করুন।',
            clear: 'মুছুন',
            linked: 'তালিকাভুক্ত সাপ্লায়ার',
            oldName: 'পুরনো নাম, সাপ্লায়ার তালিকার সাথে যুক্ত নয়'
        }
    };

    var cache = {}; // listUrl -> Promise<array>

    function injectCss() {
        if (document.getElementById('supplier-picker-css')) return;
        var css = ''
            + '.sp-wrap{position:relative;}'
            + '.sp-wrap .sp-input{padding-right:58px !important;}'
            + '.sp-badge{position:absolute;right:34px;top:50%;transform:translateY(-50%);font-size:13px;line-height:1;pointer-events:none;}'
            + '.sp-badge.ok{color:#16a34a;}.sp-badge.warn{color:#d97706;}'
            + '.sp-clear{position:absolute;right:8px;top:50%;transform:translateY(-50%);border:none;background:transparent;color:#94a3b8;'
            + 'font-size:18px;line-height:1;cursor:pointer;padding:2px 6px;border-radius:6px;}'
            + '.sp-clear:hover{color:#1e293b;background:rgba(0,0,0,.05);}'
            + '.sp-menu{position:absolute;left:0;right:0;top:calc(100% + 4px);z-index:1000;background:#fff;border:1px solid #e2e8f0;'
            + 'border-radius:10px;box-shadow:0 12px 30px -8px rgba(15,23,42,.25);max-height:240px;overflow-y:auto;display:none;padding:4px;}'
            + '.sp-menu.open{display:block;}'
            + '.sp-opt{padding:8px 10px;border-radius:7px;cursor:pointer;font-size:13px;color:#1e293b;display:flex;justify-content:space-between;gap:10px;}'
            + '.sp-opt small{color:#94a3b8;white-space:nowrap;}'
            + '.sp-opt.active,.sp-opt:hover{background:#f1f5f9;}'
            + '.sp-opt.sp-add{color:#2563eb;font-weight:600;border-top:1px dashed #e2e8f0;margin-top:2px;}'
            + '.sp-note{padding:8px 10px;font-size:12px;color:#94a3b8;}'
            + '.sp-wrap mark{background:#fef08a;color:inherit;padding:0;border-radius:2px;}';
        var el = document.createElement('style');
        el.id = 'supplier-picker-css';
        el.textContent = css;
        document.head.appendChild(el);
    }

    function esc(str) {
        return String(str == null ? '' : str).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function norm(str) {
        return String(str == null ? '' : str).trim().replace(/\s+/g, ' ').toLowerCase();
    }

    function highlight(text, q) {
        if (!q) return esc(text);
        var i = norm(text).indexOf(q);
        if (i < 0) return esc(text);
        // indexOf on the normalised string is close enough for display highlighting
        return esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
    }

    function load(listUrl, force) {
        if (!cache[listUrl] || force) {
            cache[listUrl] = fetch(listUrl, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) { return (d && d.success && d.suppliers) ? d.suppliers : []; })
                .catch(function () { delete cache[listUrl]; return []; });
        }
        return cache[listUrl];
    }

    function attach(opt) {
        injectCss();
        var t = TEXT[opt.lang] || TEXT.en;
        var input = opt.input, hidden = opt.hidden, contact = opt.contact || null;
        var list = [];
        var shown = [];
        var activeIdx = -1;
        var legacyName = ''; // unlinked name loaded on edit; kept as-is when untouched

        input.setAttribute('autocomplete', 'off');
        input.classList.add('sp-input');
        if (!input.placeholder) input.placeholder = t.placeholder;

        var wrap = document.createElement('div');
        wrap.className = 'sp-wrap';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        var badge = document.createElement('span');
        badge.className = 'sp-badge';
        wrap.appendChild(badge);

        var clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'sp-clear';
        clearBtn.title = t.clear;
        clearBtn.innerHTML = '&times;';
        wrap.appendChild(clearBtn);

        var menu = document.createElement('div');
        menu.className = 'sp-menu';
        wrap.appendChild(menu);

        function refreshBadge() {
            if (hidden.value) {
                badge.className = 'sp-badge ok';
                badge.textContent = '✔';
                badge.title = t.linked;
            } else if (input.value.trim() !== '' && legacyName && input.value.trim() === legacyName) {
                badge.className = 'sp-badge warn';
                badge.textContent = '!';
                badge.title = t.oldName;
            } else {
                badge.className = 'sp-badge';
                badge.textContent = '';
                badge.title = '';
            }
            clearBtn.style.display = input.value ? '' : 'none';
        }

        function close() {
            menu.classList.remove('open');
            activeIdx = -1;
        }

        function select(s) {
            hidden.value = s.id;
            input.value = s.name;
            if (contact && !contact.value.trim() && s.contact) contact.value = s.contact;
            close();
            refreshBadge();
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function render() {
            var q = norm(input.value);
            shown = !q ? list.slice(0, 50) : list.filter(function (s) {
                return norm(s.name).indexOf(q) >= 0 || norm(s.contact).indexOf(q) >= 0;
            }).slice(0, 50);
            var exact = q && list.some(function (s) { return norm(s.name) === q; });
            var html = shown.map(function (s, i) {
                return '<div class="sp-opt' + (i === activeIdx ? ' active' : '') + '" data-i="' + i + '">'
                    + '<span>' + highlight(s.name, q) + '</span>'
                    + (s.contact ? '<small>' + esc(s.contact) + '</small>' : '') + '</div>';
            }).join('');
            if (!shown.length) html = '<div class="sp-note">' + esc(t.empty) + '</div>';
            if (q && !exact && opt.addUrl) {
                html += '<div class="sp-opt sp-add" data-add="1">' + esc(t.add.replace('{name}', input.value.trim())) + '</div>';
            }
            menu.innerHTML = html;
            menu.classList.add('open');
        }

        function open() {
            if (!list.length) {
                menu.innerHTML = '<div class="sp-note">' + esc(t.loading) + '</div>';
                menu.classList.add('open');
            }
            load(opt.listUrl).then(function (l) {
                list = l;
                if (document.activeElement === input) render();
            });
            if (list.length) render();
        }

        function addNew() {
            var name = input.value.trim().replace(/\s+/g, ' ');
            if (!name) return;
            menu.innerHTML = '<div class="sp-note">' + esc(t.adding) + '</div>';
            fetch(opt.addUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ name: name, contact: contact ? contact.value.trim() : '' })
            })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d.success || !d.supplier) throw new Error(d.error || d.message || 'Error');
                    return load(opt.listUrl, true).then(function (l) { list = l; select(d.supplier); });
                })
                .catch(function (e) {
                    menu.innerHTML = '<div class="sp-note" style="color:#dc2626">' + esc(e.message) + '</div>';
                });
        }

        input.addEventListener('focus', open);
        input.addEventListener('input', function () {
            hidden.value = '';
            activeIdx = -1;
            refreshBadge();
            open();
        });
        input.addEventListener('keydown', function (e) {
            var opts = menu.querySelectorAll('.sp-opt');
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!menu.classList.contains('open')) { open(); return; }
                if (!opts.length) return;
                activeIdx = e.key === 'ArrowDown' ? (activeIdx + 1) % opts.length : (activeIdx - 1 + opts.length) % opts.length;
                opts.forEach(function (o, i) { o.classList.toggle('active', i === activeIdx); });
                opts[activeIdx].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter' && menu.classList.contains('open')) {
                e.preventDefault(); // never submit the form from the dropdown
                var target = activeIdx >= 0 ? opts[activeIdx] : null;
                if (!target) {
                    // No arrow selection: take the only real match
                    var real = Array.prototype.filter.call(opts, function (o) { return !o.dataset.add; });
                    if (real.length === 1) target = real[0];
                }
                if (target) target.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
            } else if (e.key === 'Escape') {
                close();
            }
        });
        input.addEventListener('blur', function () {
            setTimeout(function () {
                close();
                // Exact name typed: link it without making the user click
                if (!hidden.value && input.value.trim()) {
                    var q = norm(input.value);
                    var hit = list.filter(function (s) { return norm(s.name) === q; })[0];
                    if (hit) select(hit);
                }
                refreshBadge();
            }, 150);
        });
        menu.addEventListener('mousedown', function (e) {
            e.preventDefault();
            var el = e.target.closest('.sp-opt');
            if (!el) return;
            if (el.dataset.add) addNew();
            else select(shown[parseInt(el.dataset.i, 10)]);
        });
        clearBtn.addEventListener('click', function () {
            hidden.value = '';
            input.value = '';
            refreshBadge();
            input.focus();
        });

        var api = {
            setValue: function (id, name) {
                hidden.value = id ? String(id) : '';
                input.value = name || '';
                legacyName = (!id && name) ? String(name).trim() : '';
                refreshBadge();
                load(opt.listUrl).then(function (l) { list = l; });
            },
            reset: function () { api.setValue('', ''); },
            /** null when OK; otherwise a message to show. */
            validate: function () {
                var v = input.value.trim();
                if (!v || hidden.value) return null;
                if (legacyName && v === legacyName) return null; // untouched old unlinked name
                var q = norm(v);
                var hit = list.filter(function (s) { return norm(s.name) === q; })[0];
                if (hit) { select(hit); return null; }
                input.focus();
                return t.pick;
            },
            reload: function () { return load(opt.listUrl, true).then(function (l) { list = l; }); }
        };
        load(opt.listUrl).then(function (l) { list = l; });
        refreshBadge();
        return api;
    }

    global.SupplierPicker = { attach: attach };
})(window);
