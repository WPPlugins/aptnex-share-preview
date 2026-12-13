/**
 * Aptnex Share Preview — assets/time.js
 * Author: Aptnex
 * Author URI: https://aptnex.com/
 * Copyright (C) 2026 Aptnex
 * SPDX-License-Identifier: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Package: Aptnex\SharePreview
 */
/* Resolve a wall-clock selection in the site's timezone without guessing across DST. */
(function (root) {
    'use strict';
    function resolve(value, zone) {
        const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/.exec(value);
        if (!match) return [];
        const parts = match.slice(1).map(Number); parts[5] = parts[5] || 0;
        const wall = Date.UTC(parts[0], parts[1] - 1, parts[2], parts[3], parts[4], parts[5]);
        const date = new Date(wall);
        if (date.getUTCFullYear() !== parts[0] || date.getUTCMonth() + 1 !== parts[1] || date.getUTCDate() !== parts[2] || parts[3] > 23 || parts[4] > 59 || parts[5] > 59) return [];
        const fixed = /^([+-])(\d{2}):(\d{2})$/.exec(zone);
        if (fixed) {
            const offset = (Number(fixed[2]) * 60 + Number(fixed[3])) * 60000 * (fixed[1] === '-' ? -1 : 1);
            return [new Date(wall - offset).toISOString()];
        }
        let formatter;
        try { formatter = new Intl.DateTimeFormat('en-GB', {timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'}); }
        catch (error) { return []; }
        function local(timestamp) {
            const values = {};
            formatter.formatToParts(new Date(timestamp)).forEach(part => {values[part.type] = part.value;});
            return Date.UTC(Number(values.year), Number(values.month) - 1, Number(values.day), Number(values.hour), Number(values.minute), Number(values.second));
        }
        const offsets = new Set();
        for (let hour = -36; hour <= 36; hour += 3) {
            const sample = wall + hour * 3600000;
            offsets.add(local(sample) - sample);
        }
        return Array.from(offsets).map(offset => wall - offset).filter(candidate => local(candidate) === wall).sort().map(candidate => new Date(candidate).toISOString());
    }
    const api = {resolve};
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    else root.AptnexPreviewTime = api;
}(typeof window !== 'undefined' ? window : globalThis));
