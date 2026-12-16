/* EvalDesempeño · interacciones del frontend */
(function () {
    'use strict';

    // Auto-cierre de alertas
    document.querySelectorAll('.app-alert').forEach(function (alert) {
        setTimeout(function () {
            if (window.bootstrap && bootstrap.Alert) {
                bootstrap.Alert.getOrCreateInstance(alert).close();
            }
        }, 7000);
    });

    // Tooltips
    if (window.bootstrap && bootstrap.Tooltip) {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            new bootstrap.Tooltip(el);
        });
    }

    // Selector "Aplica / No aplica" en el cuestionario
    document.querySelectorAll('.js-applicable').forEach(function (checkbox) {
        var row = checkbox.closest('.question-row');
        if (!row) return;
        var scoreInputs = row.querySelectorAll('.js-score');
        var observation = row.querySelectorAll('.js-observation');

        function sync() {
            var applies = checkbox.checked;
            row.classList.toggle('not-applicable', !applies);
            scoreInputs.forEach(function (input) {
                input.disabled = !applies;
                if (!applies) {
                    input.value = '';
                }
            });
            observation.forEach(function (input) {
                input.disabled = !applies;
            });
            var badge = row.querySelector('.js-na-badge');
            if (badge) badge.classList.toggle('d-none', applies);
        }

        checkbox.addEventListener('change', sync);
        sync();
    });

    // Selectores de filtro con selección múltiple (áreas y personas)
    document.querySelectorAll('[data-multi-select]').forEach(function (root) {
        var checks = Array.prototype.slice.call(root.querySelectorAll('input[type="checkbox"]'));
        var label = root.querySelector('.multi-select-value');
        var placeholder = root.getAttribute('data-placeholder') || 'Todos';
        var search = root.querySelector('[data-multi-search]');

        function updateLabel() {
            if (!label) return;
            var selected = checks.filter(function (check) { return check.checked; });
            if (!selected.length) {
                label.textContent = placeholder;
            } else if (selected.length <= 2) {
                label.textContent = selected.map(function (check) {
                    return check.getAttribute('data-label') || '';
                }).filter(Boolean).join(', ');
            } else {
                label.textContent = selected.length + ' seleccionados';
            }
            root.classList.toggle('has-selection', selected.length > 0);
        }

        checks.forEach(function (check) {
            check.addEventListener('change', updateLabel);
        });

        // \"Todas\" equivale a no filtrar: se limpian las casillas para no
        // generar URLs enormes cuando hay muchos registros.
        var allButton = root.querySelector('[data-multi-all]');
        var noneButton = root.querySelector('[data-multi-none]');
        if (allButton) {
            allButton.addEventListener('click', function (event) {
                event.preventDefault();
                checks.forEach(function (check) { check.checked = false; });
                if (search) { search.value = ''; }
                checks.forEach(function (check) {
                    var option = check.closest('.multi-select-option');
                    if (option) { option.classList.remove('d-none'); }
                });
                updateLabel();
            });
        }
        if (noneButton) {
            noneButton.addEventListener('click', function (event) {
                event.preventDefault();
                checks.forEach(function (check) { check.checked = false; });
                updateLabel();
            });
        }
        if (search) {
            search.addEventListener('input', function () {
                var term = search.value.trim().toLowerCase();
                checks.forEach(function (check) {
                    var option = check.closest('.multi-select-option');
                    if (!option) return;
                    var text = option.getAttribute('data-option-label') || option.textContent.toLowerCase();
                    option.classList.toggle('d-none', term !== '' && text.indexOf(term) === -1);
                });
            });
        }

        updateLabel();
    });

    // Mostrar "Áreas a cargo" solo cuando el rol es de jefe
    var roleSelect = document.getElementById('rol');
    var roleAreaPicker = document.querySelector('[data-role-area-picker]');

    function syncRoleAreaPicker() {
        if (!roleSelect || !roleAreaPicker) return;
        var isBoss = roleSelect.value === 'jefe_inmediato' || roleSelect.value === 'jefe_area';
        roleAreaPicker.classList.toggle('d-none', !isBoss);
    }

    if (roleSelect && roleAreaPicker) {
        roleSelect.addEventListener('change', syncRoleAreaPicker);
        syncRoleAreaPicker();
    }

    // Filas dinámicas: indicadores por área y acciones para mejorar el desempeño
    document.addEventListener('click', function (event) {
        var addButton = event.target.closest('[data-add-row]');
        if (addButton) {
            event.preventDefault();
            var tbody = document.querySelector(addButton.getAttribute('data-add-row'));
            var template = document.querySelector(addButton.getAttribute('data-row-template'));
            if (!tbody || !template) return;
            var row = template.content.firstElementChild.cloneNode(true);
            tbody.appendChild(row);
            var focusable = row.querySelector('input, textarea, select');
            if (focusable) focusable.focus();
            return;
        }

        var removeButton = event.target.closest('.js-remove-row');
        if (removeButton) {
            event.preventDefault();
            var tr = removeButton.closest('tr');
            var body = tr ? tr.parentElement : null;
            if (!tr || !body) return;
            if (body.querySelectorAll('tr').length > 1) {
                tr.remove();
            } else {
                tr.querySelectorAll('input, textarea').forEach(function (field) {
                    field.value = '';
                });
            }
        }
    });

    // Confirmaciones
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var message = form.getAttribute('data-confirm') || '¿Deseas continuar?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    // Mostrar / ocultar contraseña
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var target = document.querySelector(button.getAttribute('data-toggle-password'));
            if (!target) return;
            var isPassword = target.getAttribute('type') === 'password';
            target.setAttribute('type', isPassword ? 'text' : 'password');
            var icon = button.querySelector('i');
            if (icon) {
                icon.className = isPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });
    });

    // Evitar doble envío en formularios marcados
    document.querySelectorAll('form[data-single-submit]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var submitter = form.querySelector('button[type="submit"]');
            if (submitter) {
                submitter.disabled = true;
                var label = submitter.querySelector('.btn-label');
                if (label) label.textContent = 'Guardando…';
                var spinner = document.createElement('span');
                spinner.className = 'spinner-border spinner-border-sm ms-2';
                spinner.setAttribute('role', 'status');
                submitter.appendChild(spinner);
            }
        });
    });

    // Animar barras de progreso
    document.querySelectorAll('.score-bar span').forEach(function (bar) {
        var width = bar.style.width || getComputedStyle(bar).width;
        bar.style.width = '0%';
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                bar.style.transition = 'width .7s ease';
                bar.style.width = width;
            });
        });
    });
})();
