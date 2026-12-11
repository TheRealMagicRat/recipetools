/* Recipe Tools: adds a floating Share button on Cookbook recipe pages. Plain JavaScript, no build step. */
(function () {
    'use strict';

    function recipeId() {
        var m = window.location.hash.match(/#\/recipe\/(\d+)/) || window.location.pathname.match(/\/recipe\/(\d+)/);
        return m ? parseInt(m[1], 10) : null;
    }

    function el(tag, attrs, children) {
        var e = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'text') { e.textContent = attrs[k]; } else { e.setAttribute(k, attrs[k]); }
        });
        (children || []).forEach(function (c) { e.appendChild(c); });
        return e;
    }

    function closeDialog() {
        var d = document.getElementById('rt-share-overlay');
        if (d) { d.remove(); }
    }

    function openDialog() {
        closeDialog();
        var id = recipeId();
        if (!id) { return; }
        var to = el('input', { type: 'email', id: 'rt-to', placeholder: 'name@example.com', autocomplete: 'email' });
        var note = el('textarea', { id: 'rt-note', rows: '3', placeholder: 'Optional note, e.g. "Try this one, Mom!"' });
        note.value = 'Here is a recipe for: ';
        fetch(OC.generateUrl('/apps/cookbook/api/v1/recipes/' + id), { headers: { 'requesttoken': OC.requestToken } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (d && d.name && note.value === 'Here is a recipe for: ') { note.value = 'Here is a recipe for: ' + d.name; }
            }).catch(function () {});
        var status = el('div', { 'class': 'rt-status' });
        var send = el('button', { 'class': 'primary', type: 'button', text: 'Send' });
        var cancel = el('button', { type: 'button', text: 'Cancel' });
        var box = el('div', { 'class': 'rt-dialog', role: 'dialog', 'aria-label': 'Share recipe by email' }, [
            el('h2', { text: 'Share this recipe by email' }),
            el('label', { 'for': 'rt-to', text: 'To' }), to,
            el('label', { 'for': 'rt-note', text: 'Note' }), note,
            status,
            el('div', { 'class': 'rt-buttons' }, [cancel, send])
        ]);
        var overlay = el('div', { id: 'rt-share-overlay' }, [box]);
        overlay.addEventListener('click', function (ev) { if (ev.target === overlay) { closeDialog(); } });
        cancel.addEventListener('click', closeDialog);
        send.addEventListener('click', function () {
            send.disabled = true;
            status.className = 'rt-status';
            status.textContent = 'Sending…';
            fetch(OC.generateUrl('/apps/recipetools/share'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken },
                body: JSON.stringify({ recipeId: id, to: to.value, note: note.value })
            }).then(function (r) {
                return r.json().then(function (data) { return { ok: r.ok, data: data }; });
            }).then(function (res) {
                if (res.ok) {
                    status.className = 'rt-status rt-ok';
                    status.textContent = 'Sent "' + res.data.recipe + '" to ' + res.data.to + '.';
                    setTimeout(closeDialog, 2500);
                } else {
                    status.className = 'rt-status rt-err';
                    status.textContent = (res.data && res.data.error) || 'Something went wrong.';
                    send.disabled = false;
                }
            }).catch(function () {
                status.className = 'rt-status rt-err';
                status.textContent = 'Could not reach the server.';
                send.disabled = false;
            });
        });
        document.body.appendChild(overlay);
        to.focus();
    }

    function sync() {
        var btn = document.getElementById('rt-share-button');
        if (recipeId()) {
            if (!btn) {
                btn = el('button', { id: 'rt-share-button', type: 'button', title: 'Share this recipe by email', text: 'Share' });
                btn.addEventListener('click', openDialog);
                document.body.appendChild(btn);
            }
        } else if (btn) {
            btn.remove();
            closeDialog();
        }
    }

    window.addEventListener('hashchange', sync);
    window.addEventListener('popstate', sync);
    setInterval(sync, 1000);
    document.addEventListener('DOMContentLoaded', sync);
    sync();
})();
