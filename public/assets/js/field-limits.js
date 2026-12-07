/*
 * Character limits: tells the user when they type or paste more than a field allows,
 * instead of the browser quietly cutting the text off. Added to every page by FieldLimitsFilter.
 *
 * Any <input>/<textarea> with maxlength="N" (or data-maxlength="N") is checked, and so is a field in a
 * <form data-limit-table="..."> whose name matches a column (window.FIELD_LIMITS, from the filter). Over the limit:
 * red border, a message under the field, and the form will not submit until it is fixed.
 */
(function () {
    'use strict';
    var SEL = 'input, textarea';
    var SKIP = /^(hidden|checkbox|radio|file|date|datetime-local|time|month|week|number|range|color|submit|button|reset|image)$/i;

    // the column limit for a field of a form that names its tables, e.g. workers[0][name] -> name
    function tableLimit(el) {
        var form = el.form || el.closest('form');
        var map = window.FIELD_LIMITS;
        if (!map || !form || !form.getAttribute('data-limit-table') || !el.name) { return 0; }
        var col = el.name.replace(/\[\]$/, '').replace(/^.*\[([^\]]+)\]$/, '$1');
        var tables = form.getAttribute('data-limit-table').split(',');
        for (var i = 0; i < tables.length; i++) {
            var t = map[tables[i].trim()];
            if (t && t[col]) { return t[col]; }
        }
        return 0;
    }

    function limitOf(el) {
        if (el.tagName === 'INPUT' && SKIP.test(el.type)) { return 0; }
        if (!el.hasAttribute('maxlength') && !el.hasAttribute('data-maxlength')) {
            var t = tableLimit(el);
            if (t) { el.setAttribute('data-maxlength', t); }
        }
        // move maxlength to data-maxlength so a paste is not cut silently; we report it instead
        if (el.hasAttribute('maxlength')) {
            var m = parseInt(el.getAttribute('maxlength'), 10);
            el.removeAttribute('maxlength');
            if (m > 0) { el.setAttribute('data-maxlength', m); }
        }
        return parseInt(el.getAttribute('data-maxlength'), 10) || 0;
    }

    function msgFor(el) {
        var next = el.nextElementSibling;
        if (next && next.classList.contains('field-limit-msg')) { return next; }
        var p = document.createElement('p');
        p.className = 'field-limit-msg';
        p.style.cssText = 'margin-top:4px;font-size:12px;line-height:1.3;';
        el.insertAdjacentElement('afterend', p);
        return p;
    }

    function labelOf(el) {
        if (el.getAttribute('data-label')) { return el.getAttribute('data-label'); }
        var l = el.id ? document.querySelector('label[for="' + el.id + '"]') : null;
        if (!l && el.parentElement) {
            l = el.parentElement.querySelector('label');
            if (!l && el.parentElement.parentElement) { l = el.parentElement.parentElement.querySelector(':scope > label'); }
        }
        var t = l ? l.textContent.replace(/\(\s*\*\s*\)|\*/g, '').replace(/\s+/g, ' ').trim() : '';
        return t || el.getAttribute('placeholder') || 'This field';
    }

    function check(el) {
        var max = limitOf(el);
        if (!max) { return true; }
        var len = (el.value || '').length;
        var over = len > max;
        var label = labelOf(el);
        var text = over
            ? label + ' can be at most ' + max + ' characters (you entered ' + len + ', remove ' + (len - max) + ').'
            : '';
        el.setCustomValidity(text);
        el.style.borderColor = over ? '#dc2626' : '';
        el.style.boxShadow = over ? '0 0 0 1px #dc2626' : '';
        var p = el.nextElementSibling && el.nextElementSibling.classList.contains('field-limit-msg') ? el.nextElementSibling : null;
        if (over) {
            p = p || msgFor(el);
            p.style.color = '#dc2626';
            p.textContent = text;
        } else if (len === max && len > 0) {
            p = p || msgFor(el);
            p.style.color = '#64748b';
            p.textContent = 'Maximum ' + max + ' characters reached.';
        } else if (p) {
            p.remove();
        }
        return !over;
    }

    // take the limit over before the user types or pastes
    document.addEventListener('focusin', function (e) {
        if (e.target.matches && e.target.matches(SEL)) { limitOf(e.target); }
    }, true);
    document.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches(SEL)) { check(e.target); }
    }, true);

    // block the submit and point at the first field that is too long
    document.addEventListener('submit', function (e) {
        var bad = null;
        e.target.querySelectorAll(SEL).forEach(function (el) {
            if (!check(el) && !bad) { bad = el; }
        });
        if (bad) {
            e.preventDefault();
            e.stopImmediatePropagation();
            bad.focus();
            if (bad.reportValidity) { bad.reportValidity(); }
        }
    }, true);
})();
