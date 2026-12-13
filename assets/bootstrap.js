/**
 * Aptnex Share Preview — assets/bootstrap.js
 * Author: Aptnex
 * Author URI: https://aptnex.com/
 * Copyright (C) 2026 Aptnex
 * SPDX-License-Identifier: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Package: Aptnex\SharePreview
 */
/* First-party preview entry page only: no theme or third-party scripts run here. */
(function () {
    'use strict';
    const status = document.getElementById('aptnex-preview-status');
    const opening = status.textContent;
    let generation = 0;
    function openPreview() {
        const current = ++generation;
        const fail = () => {if (current === generation) status.textContent = document.body.dataset.failure;};
        status.textContent = opening;
        let token;
        try {
            const fragment = window.location.hash;
            // Remove the credential before making any request or opening the rendered page.
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
            const match = /^#aptnex_token=([a-f0-9]{64})$/.exec(fragment);
            if (!match) {fail();return;}
            token = match[1];
            const endpoint = new URL(document.body.dataset.endpoint, window.location.href);
            if (endpoint.origin !== window.location.origin || endpoint.username || endpoint.password) {fail();return;}
            const body = JSON.stringify({token});
            token = '';
            fetch(endpoint.href, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: {'Content-Type': 'application/json'}, body
            }).then(async response => {
                if (!response.ok) throw new Error('Preview unavailable');
                const result = await response.json();
                if (current !== generation) return;
                const destination = new URL(result.url, window.location.href);
                if (destination.origin !== window.location.origin || destination.username || destination.password || destination.hash) throw new Error('Invalid destination');
                window.location.replace(destination.href);
            }).catch(fail);
        } catch (error) {token = '';fail();}
    }
    // A same-document fragment navigation does not reload this isolated page.
    window.addEventListener('hashchange', openPreview);
    openPreview();
}());
