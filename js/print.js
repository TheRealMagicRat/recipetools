/* Recipe Tools: adds a "Print Cookbook" button to Cookbook list pages. Plain JavaScript, no build step. */
(function () {
    'use strict';

    function onRecipePage() {
        return /#\/recipe\//.test(window.location.hash) || /\/recipe\//.test(window.location.pathname);
    }

    function el(tag, attrs, children) {
        var e = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'text') { e.textContent = attrs[k]; } else { e.setAttribute(k, attrs[k]); }
        });
        (children || []).forEach(function (c) { e.appendChild(c); });
        return e;
    }

    var busy = false;

    function closeDialog() {
        if (busy) { return; }
        var d = document.getElementById('rt-print-overlay');
        if (d) { d.remove(); }
    }

    function davUrl(path) {
        var user = OC.getCurrentUser().uid;
        return (OC.webroot || '') + '/remote.php/dav/files/' + encodeURIComponent(user) +
            path.split('/').map(encodeURIComponent).join('/');
    }

    function openDialog() {
        closeDialog();
        var title = el('input', { type: 'text', id: 'rt-print-title', maxlength: '80' });
        var all = el('input', { type: 'checkbox', id: 'rt-print-all' });
        all.checked = true;
        var cats = el('div', { 'class': 'rt-cats' }, [el('em', { text: 'Loading categories…' })]);
        var photoChoices = [['full', 'Full photos (best for printing)'], ['small', 'Small photos (smaller file, easy to email)'], ['none', 'No photos']];
        var photos = el('div', { 'class': 'rt-photos' });
        photoChoices.forEach(function (p, i) {
            var r = el('input', { type: 'radio', name: 'rt-photos', id: 'rt-photos-' + p[0], value: p[0] });
            if (i === 0) { r.checked = true; }
            photos.appendChild(el('label', { 'for': 'rt-photos-' + p[0] }, [r, document.createTextNode(' ' + p[1])]));
        });
        var status = el('div', { 'class': 'rt-status' });
        var create = el('button', { 'class': 'primary', type: 'button', text: 'Create PDF' });
        var cancel = el('button', { type: 'button', text: 'Cancel' });
        var box = el('div', { 'class': 'rt-dialog', role: 'dialog', 'aria-label': 'Print cookbook' }, [
            el('h2', { text: 'Print your cookbook' }),
            el('label', { 'for': 'rt-print-title', text: 'Book title' }), title,
            el('div', { 'class': 'rt-section', text: 'Categories' }),
            el('label', { 'for': 'rt-print-all', 'class': 'rt-all' }, [all, document.createTextNode(' All recipes')]),
            cats,
            el('div', { 'class': 'rt-section', text: 'Photos' }),
            photos,
            status,
            el('div', { 'class': 'rt-buttons' }, [cancel, create])
        ]);
        var overlay = el('div', { id: 'rt-print-overlay' }, [box]);
        overlay.addEventListener('click', function (ev) { if (ev.target === overlay) { closeDialog(); } });
        cancel.addEventListener('click', closeDialog);

        function catBoxes() { return Array.prototype.slice.call(cats.querySelectorAll('input[type=checkbox]')); }
        all.addEventListener('change', function () { catBoxes().forEach(function (c) { c.checked = all.checked; }); });

        fetch(OC.generateUrl('/apps/recipetools/print/categories'), { headers: { 'requesttoken': OC.requestToken } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!title.value) { title.value = d.defaultTitle || 'My Cookbook'; }
                cats.innerHTML = '';
                (d.categories || []).forEach(function (c, i) {
                    var cb = el('input', { type: 'checkbox', id: 'rt-cat-' + i, value: c.name });
                    cb.checked = true;
                    cb.addEventListener('change', function () { all.checked = catBoxes().every(function (x) { return x.checked; }); });
                    cats.appendChild(el('label', { 'for': 'rt-cat-' + i }, [cb, document.createTextNode(' ' + c.name + ' (' + c.count + ')')]));
                });
                if (!d.categories || !d.categories.length) {
                    cats.appendChild(el('em', { text: 'No recipes found in your Cookbook.' }));
                    create.disabled = true;
                }
            })
            .catch(function () { cats.innerHTML = ''; cats.appendChild(el('em', { text: 'Could not load categories.' })); });

        create.addEventListener('click', function () {
            var chosen = catBoxes().filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
            if (!chosen.length) {
                status.className = 'rt-status rt-err';
                status.textContent = 'Pick at least one category.';
                return;
            }
            var photo = (box.querySelector('input[name=rt-photos]:checked') || {}).value || 'full';
            busy = true;
            create.disabled = true;
            cancel.disabled = true;
            status.className = 'rt-status';
            status.textContent = 'Building your cookbook… A big cookbook can take a few minutes. Please keep this window open.';
            fetch(OC.generateUrl('/apps/recipetools/print'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ title: title.value, categories: all.checked ? [] : chosen, photos: photo })
            }).then(function (r) {
                return r.json().then(function (data) { return { ok: r.ok, data: data }; });
            }).then(function (res) {
                busy = false;
                cancel.disabled = false;
                if (!res.ok) {
                    status.className = 'rt-status rt-err';
                    status.textContent = (res.data && res.data.error) || 'Something went wrong.';
                    create.disabled = false;
                    return;
                }
                var d = res.data;
                status.className = 'rt-status rt-ok';
                status.textContent = 'Done: ' + d.recipes + ' recipes, ' + d.pages + ' pages, ' + d.megabytes + ' MB. Saved to Files › ' + d.folder.replace(/^\//, '') + '.';
                var links = el('div', { 'class': 'rt-links' }, [
                    el('a', { href: davUrl(d.path), download: d.name, 'class': 'button primary', text: 'Download PDF' }),
                    el('a', { href: OC.generateUrl('/f/' + d.fileId), target: '_blank', 'class': 'button', text: 'Open in Files' })
                ]);
                status.appendChild(links);
                cancel.textContent = 'Close';
                create.remove();
            }).catch(function () {
                busy = false;
                cancel.disabled = false;
                create.disabled = false;
                status.className = 'rt-status rt-err';
                status.textContent = 'Lost contact with the server. If the book was big, check Files › Cookbook PDFs in a few minutes.';
            });
        });
        document.body.appendChild(overlay);
    }

    function sync() {
        var btn = document.getElementById('rt-print-button');
        if (!onRecipePage()) {
            if (!btn) {
                btn = el('button', { id: 'rt-print-button', type: 'button', title: 'Print your cookbook to PDF', text: 'Print Cookbook' });
                btn.addEventListener('click', openDialog);
                document.body.appendChild(btn);
            }
        } else if (btn) {
            btn.remove();
        }
    }

    window.addEventListener('hashchange', sync);
    window.addEventListener('popstate', sync);
    setInterval(sync, 1000);
    document.addEventListener('DOMContentLoaded', sync);
    sync();
})();
