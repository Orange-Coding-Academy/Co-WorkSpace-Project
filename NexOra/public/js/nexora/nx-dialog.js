/* =========================================================
   NexOra — popup dialogs
   Replaces the browser's native alert() / confirm() boxes
   ("localhost says ...") with styled popups.

   Usage:
     NxDialog.alert('Saved!', { title: 'Done' });
     NxDialog.confirm('Delete this?', { variant: 'danger' }).then(ok => { ... });
     NxDialog.toast('Copied', 'success');

   Forms / links / buttons can ask for confirmation declaratively:
     <form data-confirm="Cancel this booking?" data-confirm-title="Cancel booking"
           data-confirm-ok="Yes, cancel" data-confirm-variant="danger"> ... </form>
   ========================================================= */
(function () {
    'use strict';

    if (window.NxDialog) return;

    var ICONS = { info: 'i', success: '✓', warning: '!', danger: '!' };
    var nativeAlert = window.alert ? window.alert.bind(window) : null;
    var queue = Promise.resolve();

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function open(options) {
        var opts = options || {};
        var variant = opts.variant || 'info';
        var isConfirm = opts.type === 'confirm';

        return new Promise(function (resolve) {
            if (!document.body) {
                // Page not ready yet: fall back once DOM is available
                document.addEventListener('DOMContentLoaded', function () {
                    open(options).then(resolve);
                });
                return;
            }

            var previousFocus = document.activeElement;
            var backdrop = el('div', 'nx-dialog-backdrop');
            var dialog = el('div', 'nx-dialog nx-dialog--' + variant);
            dialog.setAttribute('role', isConfirm ? 'alertdialog' : 'dialog');
            dialog.setAttribute('aria-modal', 'true');

            var titleId = 'nxDialogTitle' + Date.now();
            var msgId = 'nxDialogMsg' + Date.now();
            dialog.setAttribute('aria-labelledby', titleId);
            dialog.setAttribute('aria-describedby', msgId);

            var icon = el('div', 'nx-dialog__icon', ICONS[variant] || ICONS.info);
            icon.setAttribute('aria-hidden', 'true');

            var title = el('h2', 'nx-dialog__title', opts.title || (isConfirm ? 'Are you sure?' : 'Notice'));
            title.id = titleId;

            var message = el('p', 'nx-dialog__message', opts.message || '');
            message.id = msgId;

            var actions = el('div', 'nx-dialog__actions');
            var okBtn = el('button', 'nx-dialog__btn nx-dialog__btn--ok', opts.okText || (isConfirm ? 'Confirm' : 'OK'));
            okBtn.type = 'button';

            var cancelBtn = null;
            if (isConfirm) {
                cancelBtn = el('button', 'nx-dialog__btn nx-dialog__btn--cancel', opts.cancelText || 'Cancel');
                cancelBtn.type = 'button';
                actions.appendChild(cancelBtn);
            }
            actions.appendChild(okBtn);

            dialog.appendChild(icon);
            dialog.appendChild(title);
            dialog.appendChild(message);
            dialog.appendChild(actions);
            backdrop.appendChild(dialog);
            document.body.appendChild(backdrop);
            document.body.classList.add('nx-dialog-open');

            requestAnimationFrame(function () {
                backdrop.classList.add('is-open');
                (isConfirm && variant === 'danger' ? cancelBtn : okBtn).focus();
            });

            function close(result) {
                document.removeEventListener('keydown', onKey, true);
                backdrop.classList.remove('is-open');
                setTimeout(function () {
                    backdrop.remove();
                    if (!document.querySelector('.nx-dialog-backdrop')) {
                        document.body.classList.remove('nx-dialog-open');
                    }
                    if (previousFocus && typeof previousFocus.focus === 'function') {
                        try { previousFocus.focus(); } catch (e) { /* ignore */ }
                    }
                }, 180);
                resolve(result);
            }

            function onKey(event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    close(false);
                } else if (event.key === 'Tab') {
                    // keep focus inside the dialog
                    var items = [cancelBtn, okBtn].filter(Boolean);
                    var index = items.indexOf(document.activeElement);
                    event.preventDefault();
                    var next = event.shiftKey ? index - 1 : index + 1;
                    items[(next + items.length) % items.length].focus();
                }
            }

            okBtn.addEventListener('click', function () { close(true); });
            if (cancelBtn) cancelBtn.addEventListener('click', function () { close(false); });
            backdrop.addEventListener('click', function (event) {
                if (event.target === backdrop) close(false);
            });
            document.addEventListener('keydown', onKey, true);
        });
    }

    // One dialog at a time
    function enqueue(options) {
        var result = queue.then(function () { return open(options); });
        queue = result.catch(function () { });
        return result;
    }

    function toast(message, variant, timeout) {
        if (!document.body) return;
        var stack = document.querySelector('.nx-toast-stack');
        if (!stack) {
            stack = el('div', 'nx-toast-stack');
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }

        var item = el('div', 'nx-toast nx-toast--' + (variant || 'success'));
        item.setAttribute('role', variant === 'danger' ? 'alert' : 'status');
        item.appendChild(el('span', '', message));

        var closeBtn = el('button', 'nx-toast__close', '×');
        closeBtn.type = 'button';
        closeBtn.setAttribute('aria-label', 'Close');
        item.appendChild(closeBtn);
        stack.appendChild(item);

        requestAnimationFrame(function () { item.classList.add('is-open'); });

        function remove() {
            item.classList.remove('is-open');
            setTimeout(function () { item.remove(); }, 200);
        }

        closeBtn.addEventListener('click', remove);
        setTimeout(remove, timeout || 4500);
    }

    window.NxDialog = {
        alert: function (message, options) {
            var opts = Object.assign({}, options || {}, { type: 'alert', message: message });
            return enqueue(opts);
        },
        confirm: function (message, options) {
            var opts = Object.assign({ variant: 'warning' }, options || {}, { type: 'confirm', message: message });
            return enqueue(opts);
        },
        toast: toast,
        nativeAlert: nativeAlert
    };

    // Any leftover alert() call now opens the popup instead of the browser box
    window.alert = function (message) {
        window.NxDialog.alert(message);
    };

    // ---------------------------------------------------------
    // Declarative confirmations: data-confirm on forms, links, buttons
    // ---------------------------------------------------------
    function confirmOptions(node) {
        return {
            title: node.getAttribute('data-confirm-title') || 'Are you sure?',
            okText: node.getAttribute('data-confirm-ok') || 'Confirm',
            cancelText: node.getAttribute('data-confirm-cancel') || 'Cancel',
            variant: node.getAttribute('data-confirm-variant') || 'warning'
        };
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) return;

        if (form.dataset.nxConfirmed === '1') {
            delete form.dataset.nxConfirmed;
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        var submitter = event.submitter || null;

        window.NxDialog.confirm(form.getAttribute('data-confirm'), confirmOptions(form))
            .then(function (ok) {
                if (!ok) return;
                form.dataset.nxConfirmed = '1';
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
                } else {
                    HTMLFormElement.prototype.submit.call(form);
                }
            });
    }, true);

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest && event.target.closest('a[data-confirm], button[data-confirm]');
        if (!trigger || trigger.form && trigger.form.hasAttribute('data-confirm')) return;

        if (trigger.dataset.nxConfirmed === '1') {
            delete trigger.dataset.nxConfirmed;
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        window.NxDialog.confirm(trigger.getAttribute('data-confirm'), confirmOptions(trigger))
            .then(function (ok) {
                if (!ok) return;
                trigger.dataset.nxConfirmed = '1';
                trigger.click();
            });
    }, true);
})();
