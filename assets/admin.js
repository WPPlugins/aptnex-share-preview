/**
 * Aptnex Share Preview — assets/admin.js
 * Author: Aptnex
 * Author URI: https://aptnex.com/
 * Copyright (C) 2026 Aptnex
 * SPDX-License-Identifier: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Package: Aptnex\SharePreview
 */
/* Uncompiled, human-readable source shared by both WordPress editors and the dashboard. */
(function (wp, config, time) {
    'use strict';
    const {createElement: h, useState, useEffect, useRef, createRoot} = wp.element;
    const {Button, TextControl, SelectControl, Notice, Spinner} = wp.components;
    const {__, sprintf} = wp.i18n;
    const label = status => ({active: __('Active', 'aptnex-share-preview'), expired: __('Expired', 'aptnex-share-preview'), revoked: __('Revoked', 'aptnex-share-preview'), none: __('No link', 'aptnex-share-preview')})[status] || status;
    const request = (id, method = 'GET', data) => wp.apiFetch({url: config.root + encodeURIComponent(id) + '/link', method, data, headers: {'X-WP-Nonce': config.nonce}, cache: 'no-store'});
    const units = [{label: __('Minutes', 'aptnex-share-preview'), value: '60'}, {label: __('Hours', 'aptnex-share-preview'), value: '3600'}, {label: __('Days', 'aptnex-share-preview'), value: '86400'}];
    function defaultParts(seconds) {
        const unit = seconds % 86400 === 0 ? 86400 : seconds % 3600 === 0 ? 3600 : seconds % 60 === 0 ? 60 : 1;
        return {amount: String(seconds / unit), unit: String(unit)};
    }
    function PreviewControl({id, status, type, dirty = false, saving = false}) {
        const [meta, setMeta] = useState(null), [busy, setBusy] = useState(false), [error, setError] = useState(''), [message, setMessage] = useState(''), [url, setUrl] = useState('');
        const [confirmation, setConfirmation] = useState('');
        const confirmRef = useRef(null), actionRef = useRef(null);
        useEffect(() => {if (confirmation && confirmRef.current) confirmRef.current.focus();}, [confirmation]);
        const [reload, setReload] = useState(0);
        const [mode, setMode] = useState('default'), [amount, setAmount] = useState(defaultParts(config.defaultDuration).amount), [unit, setUnit] = useState(defaultParts(config.defaultDuration).unit);
        const [exact, setExact] = useState(''), [choice, setChoice] = useState('');
        const linkRef = useRef(null), mounted = useRef(true), generation = useRef(0);
        useEffect(() => {mounted.current = true; return () => {mounted.current = false; generation.current++;};}, []);
        const available = ['draft', 'pending', 'future'].includes(status) && config.allowedTypes.includes(type);
        useEffect(() => {
            const current = ++generation.current; setUrl(''); setMeta(null); setError(''); setMessage(''); setBusy(false); setConfirmation('');
            request(id).then(value => {if (mounted.current && current === generation.current) setMeta(value);}).catch(failure => {if (mounted.current && current === generation.current) setError(failure.message || __('Unable to load preview status.', 'aptnex-share-preview'));});
        }, [id, status, type, reload]);
        useEffect(() => {
            if (!meta || meta.status !== 'active') return;
            let timer;
            const schedule = () => {
                const remaining = meta.expires_at * 1000 - Date.now();
                if (remaining <= 0) {setUrl('');setMessage('');setMeta(value => value && value.status === 'active' ? {...value, status: 'expired'} : value);}
                else timer = window.setTimeout(schedule, Math.min(2147483647, remaining + 100));
            };
            schedule(); return () => window.clearTimeout(timer);
        }, [meta && meta.status, meta && meta.expires_at]);
        const dates = exact ? time.resolve(exact, config.timezone) : [];
        async function mutate(revoke, confirmed = false) {
            if (!meta || busy) return;
            if (!confirmed && (revoke || meta.version > 0)) {actionRef.current = document.activeElement;setConfirmation(revoke ? 'revoke' : 'generate');return;}
            setConfirmation('');
            const body = {expected_version: meta.version};
            if (!revoke && mode === 'duration') {
                const seconds = Number(amount) * Number(unit);
                if (!/^\d+$/.test(amount) || !Number.isSafeInteger(seconds) || seconds < 60 || seconds > 7776000) {setError(__('Choose a duration between one minute and 90 days.', 'aptnex-share-preview')); return;}
                body.duration_seconds = seconds;
            }
            if (!revoke && mode === 'exact') {
                const date = dates.length === 1 ? dates[0] : dates.includes(choice) ? choice : '';
                if (!date) {setError(__('Choose a valid site-local time. If it occurs twice, select the intended UTC time.', 'aptnex-share-preview')); return;}
                body.expires_at = date.replace('.000Z', 'Z');
            }
            const current = ++generation.current;
            setBusy(true); setError(''); setMessage(''); setUrl('');
            try {
                const value = await request(id, revoke ? 'DELETE' : 'POST', body);
                if (!mounted.current || current !== generation.current) return;
                setMeta(value); setUrl(value.url || '');
                const text = revoke ? __('Preview revoked.', 'aptnex-share-preview') : __('Preview created. Copy this link now; it cannot be retrieved after leaving this screen.', 'aptnex-share-preview');
                setMessage(text); wp.a11y.speak(text);
            } catch (failure) {
                if (!mounted.current || current !== generation.current) return;
                let text = failure.message || __('The request did not complete. Check the current status before trying again.', 'aptnex-share-preview');
                try {const value = await request(id); if (mounted.current && current === generation.current) setMeta(value);}
                catch (ignored) {if (mounted.current) setMeta(null);}
                if (failure.data && failure.data.status === 409) text = __('The link changed in another window. Its status has been refreshed. Review it before trying again.', 'aptnex-share-preview');
                if (mounted.current && current === generation.current) setError(text);
            } finally {if (mounted.current && current === generation.current) setBusy(false);}
        }
        async function copy() {
            if (!url) return;
            try {await navigator.clipboard.writeText(url); setMessage(__('Link copied.', 'aptnex-share-preview')); wp.a11y.speak(__('Link copied.', 'aptnex-share-preview'));}
            catch (failure) {if (linkRef.current) {linkRef.current.focus(); linkRef.current.select();} setMessage(__('Select the link and copy it manually.', 'aptnex-share-preview'));}
        }
        const children = [h('p', {key: 'saved'}, __('Anyone with the link can view the latest saved content. Save your changes before sharing. Uploaded media is not made private.', 'aptnex-share-preview'))];
        if (error) children.push(h(Notice, {key: 'error', status: 'error', isDismissible: false}, error));
        if (message) children.push(h(Notice, {key: 'notice', status: 'success', isDismissible: false}, message));
        if (!available) children.push(h('p', {key: 'unavailable'}, status === 'auto-draft' ? __('Save a draft to enable sharing.', 'aptnex-share-preview') : __('Sharing is unavailable for this content status or type.', 'aptnex-share-preview')));
        if (!meta && !error) children.push(h(Spinner, {key: 'loading'}));
        children.push(h(Button, {key: 'refresh', type: 'button', variant: 'tertiary', disabled: busy, onClick: () => setReload(value => value + 1)}, __('Refresh status', 'aptnex-share-preview')));
        if (meta) {
            const effectiveStatus = meta.status === 'active' && meta.expires_at <= Math.floor(Date.now() / 1000) ? 'expired' : meta.status;
            // translators: %s: The current preview link status.
            children.push(h('p', {key: 'status', className: 'aptnex-sp-status'}, sprintf(__('Status: %s', 'aptnex-share-preview'), label(effectiveStatus))));
            // translators: %1$s: Site-local expiration timestamp. %2$s: Site timezone name.
            if (meta.expires_local) children.push(h('p', {key: 'expiry'}, sprintf(__('Expires: %1$s (%2$s)', 'aptnex-share-preview'), meta.expires_local, config.timezone)));
            if (available) {
                children.push(h(SelectControl, {key: 'mode', label: __('Expiry', 'aptnex-share-preview'), value: mode, onChange: setMode, disabled: busy, options: [{label: __('Site default', 'aptnex-share-preview'), value: 'default'}, {label: __('Custom duration', 'aptnex-share-preview'), value: 'duration'}, {label: __('Exact date and time', 'aptnex-share-preview'), value: 'exact'}]}));
                if (mode === 'duration') {
                    children.push(h(TextControl, {key: 'amount', label: __('Duration', 'aptnex-share-preview'), type: 'number', min: 1, step: 1, value: amount, onChange: setAmount, disabled: busy}));
                    children.push(h(SelectControl, {key: 'unit', label: __('Duration unit', 'aptnex-share-preview'), value: unit, onChange: setUnit, options: units.concat([{label: __('Seconds', 'aptnex-share-preview'), value: '1'}]), disabled: busy}));
                }
                if (mode === 'exact') {
                    // translators: %s: Site timezone name.
                    children.push(h(TextControl, {key: 'exact', label: sprintf(__('Expiration in %s', 'aptnex-share-preview'), config.timezone), type: 'datetime-local', value: exact, onChange: value => {setExact(value);setChoice('');}, onInput: event => {setExact(event.currentTarget.value);setChoice('');}, disabled: busy}));
                    if (dates.length > 1) children.push(h(SelectControl, {key: 'offset', label: __('This time occurs twice. Choose the intended UTC time.', 'aptnex-share-preview'), value: choice, onChange: setChoice, options: [{label: __('Choose a time', 'aptnex-share-preview'), value: ''}].concat(dates.map(value => ({label: value, value}))), disabled: busy}));
                }
                children.push(h(Button, {key: 'generate', type: 'button', variant: 'primary', disabled: busy || saving || dirty, isBusy: busy, onClick: () => mutate(false)}, meta.version ? __('Regenerate link', 'aptnex-share-preview') : __('Generate link', 'aptnex-share-preview')));
                if (dirty || saving) children.push(h('p', {key: 'dirty'}, __('Save the post and wait for saving to finish before generating a link.', 'aptnex-share-preview')));
            }
            if (meta.version > 0 && meta.status !== 'revoked') children.push(h(Button, {key: 'revoke', type: 'button', variant: 'secondary', isDestructive: true, disabled: busy, onClick: () => mutate(true)}, __('Revoke link', 'aptnex-share-preview')));
            if (!url && meta.version > 0) children.push(h('p', {key: 'once'}, __('Previously generated URLs cannot be retrieved. Regenerate to obtain a new link.', 'aptnex-share-preview')));
        }
        if (confirmation) children.push(h('div', {key: 'confirm', role: 'group', 'aria-label': __('Confirm preview action', 'aptnex-share-preview'), className: 'aptnex-sp-confirm'},
            h('p', {role: 'alert'}, confirmation === 'revoke' ? __('Revoke this preview link immediately?', 'aptnex-share-preview') : __('Generate a new link? Every previously shared link for this content will stop working.', 'aptnex-share-preview')),
            h(Button, {ref: confirmRef, type: 'button', variant: 'primary', onClick: () => mutate(confirmation === 'revoke', true)}, __('Confirm', 'aptnex-share-preview')),
            h(Button, {type: 'button', variant: 'tertiary', onClick: () => {setConfirmation('');if (actionRef.current) actionRef.current.focus();}}, __('Cancel', 'aptnex-share-preview'))));
        if (url) children.push(h('div', {key: 'link'}, h('label', null, __('New preview link', 'aptnex-share-preview'), h('input', {ref: linkRef, type: 'text', readOnly: true, value: url, className: 'aptnex-sp-url', onFocus: event => event.target.select()})), h(Button, {type: 'button', variant: 'secondary', onClick: copy}, __('Copy link', 'aptnex-share-preview'))));
        return h('div', {className: 'aptnex-sp-controls', 'aria-busy': busy}, children);
    }
    function DashboardAction({id, initialVersion, initialStatus}) {
        const [meta, setMeta] = useState({version: initialVersion, status: initialStatus}), [busy, setBusy] = useState(false), [error, setError] = useState(''), [confirm, setConfirm] = useState(false);
        async function revoke(confirmed = false) {
            if (!confirmed) {setConfirm(true);return;}
            setConfirm(false);
            setBusy(true); setError('');
            try {
                const value = await request(id, 'DELETE', {expected_version: meta.version}); setMeta(value);
                const cell = document.getElementById('aptnex-status-' + id); if (cell) cell.textContent = label(value.status);
                wp.a11y.speak(__('Preview revoked.', 'aptnex-share-preview'));
            } catch (failure) {
                setError(failure.message || __('Unable to revoke the link.', 'aptnex-share-preview'));
                try {const value = await request(id);setMeta(value);const cell = document.getElementById('aptnex-status-' + id);if(cell) cell.textContent=label(value.status);} catch (ignored) { /* Keep the error visible; never retry mutation automatically. */ }
            } finally {setBusy(false);}
        }
        return h('div', null, meta.status !== 'revoked' && h(Button, {type: 'button', variant: 'secondary', isDestructive: true, disabled: busy, isBusy: busy, onClick: () => revoke(false)}, __('Revoke link', 'aptnex-share-preview')), meta.status === 'revoked' && h('span', null, __('Revoked', 'aptnex-share-preview')), error && h('p', {role: 'alert'}, error), confirm && h('div', {role: 'group', 'aria-label': __('Confirm preview action', 'aptnex-share-preview')}, h('p', {role: 'alert'}, __('Revoke this preview link immediately?', 'aptnex-share-preview')), h(Button, {type: 'button', variant: 'primary', onClick: () => revoke(true)}, __('Confirm', 'aptnex-share-preview')), h(Button, {type: 'button', variant: 'tertiary', onClick: () => setConfirm(false)}, __('Cancel', 'aptnex-share-preview'))));
    }
    document.querySelectorAll('.aptnex-sp-editor').forEach(node => createRoot(node).render(h(PreviewControl, {id: Number(node.dataset.postId), status: node.dataset.postStatus, type: node.dataset.postType})));
    document.querySelectorAll('.aptnex-sp-row').forEach(node => createRoot(node).render(h(DashboardAction, {id: Number(node.dataset.postId), initialVersion: Number(node.dataset.version), initialStatus: node.dataset.status})));
    if (config.blockEditor) {
        const Panel = wp.editor.PluginDocumentSettingPanel;
        function Sidebar() {
            const post = wp.data.useSelect(select => {
                const store = select('core/editor'), current = store.getCurrentPost();
                return {id: store.getCurrentPostId(), type: store.getCurrentPostType(), status: current.status, dirty: store.isEditedPostDirty(), saving: store.isSavingPost()};
            }, []);
            if (!post.id || !Panel) return null;
            return h(Panel, {name: 'aptnex-share-preview', title: __('Share Preview', 'aptnex-share-preview')}, h(PreviewControl, {key: post.id, ...post}));
        }
        wp.plugins.registerPlugin('aptnex-share-preview', {render: Sidebar});
    }
}(window.wp, window.aptnexSP, window.AptnexPreviewTime));
