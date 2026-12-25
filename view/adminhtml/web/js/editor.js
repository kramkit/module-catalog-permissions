define([
    'Magento_Ui/js/modal/confirm',
    'KramKit_CatalogPermissions/js/conditions'
], function (confirm, conditions) {
    'use strict';

    return function (config, form) {
        var target = form.querySelector('#kcp-target'),
            status = form.querySelector('#kcp-status'),
            picker = form.querySelector('#kcp-picker'),
            categoryIds = form.querySelector('#kcp-categories'),
            targetFields = form.querySelectorAll('[data-product-target]'),
            cta = form.querySelector('#kcp-cta'),
            path = form.querySelector('[data-role="notice-path"]'),
            updatePath = function () {
                var enabled = ['quote', 'wholesale', 'custom'].indexOf(cta.value) !== -1,
                    input = path.querySelector('input');

                path.hidden = !enabled;
                input.disabled = !enabled;
                input.required = enabled;
            },
            updateTargets = function () {
                targetFields.forEach(function (field) {
                    var control = field.querySelector('input, textarea'),
                        selected = field.getAttribute('data-product-target') === target.value;

                    field.hidden = !selected;
                    control.disabled = !selected;
                    control.required = selected;
                });
            };

        if (picker) {
            picker.parentElement.hidden = false;
            form.querySelector('[data-role="add-category"]').addEventListener('click', function () {
                var ids = categoryIds.value.split(/[\s,]+/).filter(Boolean);
                if (ids.indexOf(picker.value) === -1) {
                    ids.push(picker.value);
                }
                categoryIds.value = ids.join(', ');
                categoryIds.focus();
            });
        }
        target.addEventListener('change', updateTargets);
        updateTargets();
        cta.addEventListener('change', updatePath);
        updatePath();
        form.querySelectorAll('.kcp-condition-builder').forEach(conditions);
        form.addEventListener('submit', function (event) {
            var submitter = event.submitter;

            if (status.value !== 'active' || (submitter && submitter.getAttribute('data-role') !== 'save-rule')) {
                return;
            }

            event.preventDefault();
            confirm({
                title: config.activeTitle,
                content: config.activeMessage,
                actions: {
                    confirm: function () {
                        HTMLFormElement.prototype.submit.call(form);
                    }
                }
            });
        });
    };
});
