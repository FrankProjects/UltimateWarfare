/**
 * Safe HTML building for every page: escapeHtml() for single values, and the html`...` tagged template,
 * which escapes every ${value} so a forgotten escape can't happen. Load this before the other scripts.
 */

const HTML_ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

/**
 * Escapes text for use in HTML, in element content and in quoted attributes alike. Null and undefined become ''
 */
function escapeHtml(text) {
    return String(text ?? '').replace(/[&<>"']/g, function (character) {
        return HTML_ESCAPES[character];
    });
}

/**
 * HTML that is safe to insert as it is: the result of html`...`
 */
class SafeHtml {
    constructor(value) {
        this.value = value;
    }

    toString() {
        return this.value;
    }
}

function htmlValue(value) {
    if (value instanceof SafeHtml) {
        return value.value;
    }
    if (Array.isArray(value)) {
        return value.map(htmlValue).join('');
    }
    // So that ${condition && html`...`} adds nothing when the condition is false
    if (value === null || value === undefined || value === false) {
        return '';
    }
    return escapeHtml(value);
}

/**
 * Tagged template that escapes every ${value}: element.innerHTML = html`<td>${player.name}</td>`.
 * Arrays are joined, so lists work: html`<ul>${items.map(item => html`<li>${item.name}</li>`)}</ul>`,
 * and false, null and undefined add nothing: ${isOwner && html`<span>You</span>`}.
 * Write fixed markup in the template itself and nest html`...` results with ${...}, never with +:
 * a string built with + is escaped again
 */
function html(strings, ...values) {
    let result = strings[0];
    values.forEach(function (value, index) {
        result += htmlValue(value) + strings[index + 1];
    });
    return new SafeHtml(result);
}
