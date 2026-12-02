// BantuIT - interaksi UI (tanpa inline script, aman untuk CSP).
// Nama berkas dari pengguna selalu dimasukkan lewat textContent (bukan innerHTML).
(function () {
    'use strict';

    var ICON_BASE = '/assets/icons/';

    function icon(name, size) {
        var img = document.createElement('img');
        img.src = ICON_BASE + name + '.svg';
        img.width = size;
        img.height = size;
        img.alt = '';
        img.className = 'icon';
        return img;
    }

    function formatBytes(bytes) {
        if (bytes < 1024 * 1024) {
            return Math.max(1, Math.round(bytes / 1024)) + ' KB';
        }
        return (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB';
    }

    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }

    // ------------------------------------------------------------------ konfirmasi
    document.addEventListener('submit', function (event) {
        var message = event.target.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });

    // ------------------------------------------------------------------ sidebar (mobile)
    document.addEventListener('click', function (event) {
        var sidebar = document.getElementById('sidebar');
        if (!sidebar) {
            return;
        }
        if (event.target.closest('[data-toggle-sidebar]')) {
            sidebar.classList.toggle('is-open');
        } else if (sidebar.classList.contains('is-open') && !sidebar.contains(event.target)) {
            sidebar.classList.remove('is-open');
        }
    });

    // Tutup menu <details> saat klik di luar
    document.addEventListener('click', function (event) {
        document.querySelectorAll('details.account-menu[open], details.row-menu[open]').forEach(function (menu) {
            if (!menu.contains(event.target)) {
                menu.removeAttribute('open');
            }
        });
    });

    // ------------------------------------------------------------------ form auto-submit
    document.querySelectorAll('form[data-autosubmit]').forEach(function (form) {
        form.addEventListener('change', function (event) {
            if (event.target.matches('select, input[type="checkbox"]')) {
                if (form.requestSubmit) {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }
        });
    });

    // ------------------------------------------------------------------ tampilkan kata sandi
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.getAttribute('data-toggle-password'));
            if (!input) {
                return;
            }
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', show ? 'true' : 'false');
            button.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        });
    });

    // ------------------------------------------------------------------ kekuatan kata sandi
    var STRENGTH_LABELS = ['Kekuatan kata sandi', 'Kata sandi sangat lemah', 'Kata sandi lemah', 'Kata sandi cukup kuat', 'Kata sandi kuat'];
    document.querySelectorAll('input[data-strength]').forEach(function (input) {
        var meter = document.getElementById(input.getAttribute('data-strength'));
        if (!meter) {
            return;
        }
        var label = meter.querySelector('.strength-label');
        input.addEventListener('input', function () {
            var value = input.value;
            var checks = [value.length >= 12, /\p{Lu}/u.test(value), /\p{Ll}/u.test(value), /\d/.test(value), /[^\p{L}\d]/u.test(value)];
            var passed = checks.filter(Boolean).length;
            var score = value === '' ? 0 : Math.max(1, Math.floor(passed * 4 / 5));
            if (value.length < 12) {
                score = Math.min(score, 2);
            }
            meter.setAttribute('data-score', String(score));
            label.textContent = STRENGTH_LABELS[score];
        });
    });

    // ------------------------------------------------------------------ hitung mundur
    var countdowns = document.querySelectorAll('[data-countdown]');
    var lockedButtons = document.querySelectorAll('[data-unlock-after]');
    if (countdowns.length || lockedButtons.length) {
        var started = Date.now();
        var tick = function () {
            var elapsed = Math.floor((Date.now() - started) / 1000);
            countdowns.forEach(function (el) {
                var left = Math.max(0, parseInt(el.getAttribute('data-countdown'), 10) - elapsed);
                el.textContent = pad(Math.floor(left / 60)) + ':' + pad(left % 60);
            });
            lockedButtons.forEach(function (button) {
                var left = parseInt(button.getAttribute('data-unlock-after'), 10) - elapsed;
                if (left <= 0 && button.disabled) {
                    button.disabled = false;
                    button.classList.remove('is-locked');
                    button.classList.add('btn-primary');
                    button.textContent = button.getAttribute('data-unlock-label') || 'Kirim';
                }
            });
        };
        tick();
        setInterval(tick, 1000);
    }

    // ------------------------------------------------------------------ lampiran (dropzone)
    var ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'pdf', 'docx'];

    function fileProblem(file, maxBytes) {
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (ALLOWED_EXT.indexOf(ext) === -1) {
            return 'Jenis berkas tidak didukung';
        }
        if (file.size > maxBytes) {
            return 'Melebihi 10 MB';
        }
        return '';
    }

    document.querySelectorAll('input[data-file-list]').forEach(function (input) {
        var list = document.getElementById(input.getAttribute('data-file-list'));
        var zone = input.closest('[data-dropzone]');
        var maxFiles = parseInt(input.getAttribute('data-max-files'), 10);
        var maxBytes = parseInt(input.getAttribute('data-max-bytes'), 10);

        function removeAt(index) {
            if (typeof DataTransfer === 'undefined') {
                input.value = '';
            } else {
                var dt = new DataTransfer();
                Array.prototype.forEach.call(input.files, function (file, i) {
                    if (i !== index) {
                        dt.items.add(file);
                    }
                });
                input.files = dt.files;
            }
            render();
        }

        function render() {
            list.textContent = '';
            Array.prototype.forEach.call(input.files, function (file, index) {
                var item = document.createElement('li');
                item.className = 'file-item';
                item.appendChild(icon('file-image-blue-18', 18));

                var name = document.createElement('span');
                name.className = 'file-item-name';
                name.textContent = file.name + ' · ' + formatBytes(file.size);
                var problem = fileProblem(file, maxBytes);
                if (problem) {
                    var warn = document.createElement('span');
                    warn.className = 'field-error';
                    warn.textContent = ' — ' + problem;
                    name.appendChild(warn);
                }
                item.appendChild(name);

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'icon-button';
                remove.setAttribute('aria-label', 'Hapus ' + file.name);
                remove.appendChild(icon('x-gray-16', 16));
                remove.addEventListener('click', function () {
                    removeAt(index);
                });
                item.appendChild(remove);
                list.appendChild(item);
            });
            if (input.files.length > maxFiles) {
                var note = document.createElement('li');
                note.className = 'field-error';
                note.textContent = 'Maksimal ' + Math.max(0, maxFiles) + ' lampiran lagi.';
                list.appendChild(note);
            }
        }

        input.addEventListener('change', render);
        if (zone) {
            ['dragenter', 'dragover'].forEach(function (type) {
                zone.addEventListener(type, function () { zone.classList.add('is-dragover'); });
            });
            ['dragleave', 'drop'].forEach(function (type) {
                zone.addEventListener(type, function () { zone.classList.remove('is-dragover'); });
            });
        }
    });

    // Lampiran pada balasan: tampilkan nama berkas yang dipilih
    document.querySelectorAll('input[data-file-summary]').forEach(function (input) {
        var label = input.closest('label').querySelector('[data-file-label]');
        input.addEventListener('change', function () {
            var names = Array.prototype.map.call(input.files, function (f) { return f.name; });
            label.textContent = names.length ? names.join(', ') : 'Lampirkan berkas';
        });
    });

    // Tandai lampiran lama yang akan dihapus (halaman edit tiket)
    document.querySelectorAll('[data-remove-toggle]').forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            checkbox.closest('.file-item').classList.toggle('is-removed', checkbox.checked);
        });
    });

    // Fokus ke formulir kategori saat membuka #editor
    if (location.hash === '#editor') {
        var nameInput = document.getElementById('name');
        if (nameInput) {
            nameInput.focus();
        }
    }

    // ------------------------------------------------------------------ editor foto profil
    var photoForm = document.querySelector('[data-photo-editor]');
    if (photoForm) {
        initPhotoEditor(photoForm);
    }

    function initPhotoEditor(form) {
        var input = form.querySelector('[data-photo-input]');
        var canvas = form.querySelector('[data-photo-canvas]');
        var ctx = canvas.getContext('2d');
        var zoomInput = form.querySelector('[data-photo-zoom]');
        var zoomValue = form.querySelector('[data-photo-zoom-value]');
        var rotateButton = form.querySelector('[data-photo-rotate]');
        var empty = form.querySelector('[data-photo-empty]');
        var nameEl = form.querySelector('[data-photo-name]');
        var metaEl = form.querySelector('[data-photo-meta]');
        var buttonText = form.querySelector('[data-photo-button]');
        var previews = document.querySelectorAll('[data-photo-preview]');
        var currents = document.querySelectorAll('[data-photo-current]');

        var SIZE = canvas.width;              // 640 (ditampilkan 320px)
        var CIRCLE = SIZE * 0.9;              // diameter lingkaran potong (288px pada 320px)
        var MAX_BYTES = 5 * 1024 * 1024;
        var state = { img: null, zoom: 1, rotation: 0, x: 0, y: 0, type: 'image/jpeg' };

        function rotatedSize() {
            var w = state.img.naturalWidth;
            var h = state.img.naturalHeight;
            return state.rotation % 2 === 0 ? { w: w, h: h } : { w: h, h: w };
        }

        // Skala dasar: gambar selalu menutupi lingkaran
        function baseScale() {
            var size = rotatedSize();
            return CIRCLE / Math.min(size.w, size.h);
        }

        function clampOffset() {
            var size = rotatedSize();
            var s = baseScale() * state.zoom;
            var maxX = Math.max(0, (size.w * s - CIRCLE) / 2);
            var maxY = Math.max(0, (size.h * s - CIRCLE) / 2);
            state.x = Math.min(maxX, Math.max(-maxX, state.x));
            state.y = Math.min(maxY, Math.max(-maxY, state.y));
        }

        // Gambar ke konteks target. ratio = ukuran target / diameter lingkaran.
        function paint(context, size, ratio) {
            var s = baseScale() * state.zoom * ratio;
            var w = state.img.naturalWidth * s;
            var h = state.img.naturalHeight * s;
            context.clearRect(0, 0, size, size);
            context.save();
            context.translate(size / 2 + state.x * ratio, size / 2 + state.y * ratio);
            context.rotate(state.rotation * Math.PI / 2);
            context.drawImage(state.img, -w / 2, -h / 2, w, h);
            context.restore();
        }

        function draw() {
            if (!state.img) {
                return;
            }
            clampOffset();
            paint(ctx, SIZE, 1);
            ctx.beginPath();
            ctx.arc(SIZE / 2, SIZE / 2, CIRCLE / 2, 0, Math.PI * 2);
            ctx.lineWidth = 4;
            ctx.strokeStyle = '#ffffff';
            ctx.stroke();
            previews.forEach(function (preview) {
                paint(preview.getContext('2d'), preview.width, preview.width / CIRCLE);
            });
        }

        function reset() {
            state.zoom = 1;
            state.rotation = 0;
            state.x = 0;
            state.y = 0;
            zoomInput.value = '100';
            zoomValue.textContent = '100%';
        }

        input.addEventListener('change', function () {
            var file = input.files[0];
            if (!file) {
                return;
            }
            if (['image/jpeg', 'image/png'].indexOf(file.type) === -1 || file.size > MAX_BYTES) {
                nameEl.textContent = file.name;
                metaEl.textContent = 'Hanya JPG atau PNG, maksimal 5 MB.';
                metaEl.className = 'field-error';
                input.value = '';
                return;
            }
            var reader = new FileReader();
            reader.onload = function () {
                var img = new Image();
                img.onload = function () {
                    state.img = img;
                    state.type = file.type;
                    reset();
                    nameEl.textContent = file.name;
                    metaEl.className = 'upload-meta';
                    metaEl.textContent = formatBytes(file.size) + ' · JPG, PNG · Maks. 5 MB';
                    buttonText.textContent = 'Pilih foto lain';
                    canvas.hidden = false;
                    empty.hidden = true;
                    zoomInput.disabled = false;
                    rotateButton.disabled = false;
                    previews.forEach(function (p) { p.hidden = false; });
                    currents.forEach(function (c) { c.hidden = true; });
                    draw();
                };
                img.src = reader.result;
            };
            reader.readAsDataURL(file);
        });

        zoomInput.addEventListener('input', function () {
            state.zoom = parseInt(zoomInput.value, 10) / 100;
            zoomValue.textContent = zoomInput.value + '%';
            draw();
        });

        rotateButton.addEventListener('click', function () {
            state.rotation = (state.rotation + 1) % 4;
            draw();
        });

        var drag = null;
        canvas.addEventListener('pointerdown', function (event) {
            if (!state.img) {
                return;
            }
            canvas.setPointerCapture(event.pointerId);
            drag = { x: event.clientX, y: event.clientY, startX: state.x, startY: state.y };
        });
        canvas.addEventListener('pointermove', function (event) {
            if (!drag) {
                return;
            }
            var factor = SIZE / canvas.clientWidth;
            state.x = drag.startX + (event.clientX - drag.x) * factor;
            state.y = drag.startY + (event.clientY - drag.y) * factor;
            draw();
        });
        ['pointerup', 'pointercancel'].forEach(function (type) {
            canvas.addEventListener(type, function () { drag = null; });
        });

        // Kirim hasil potongan (512×512). Server tetap memvalidasi & meng-encode ulang.
        form.addEventListener('submit', function (event) {
            if (!state.img || typeof DataTransfer === 'undefined' || !HTMLCanvasElement.prototype.toBlob) {
                return;
            }
            event.preventDefault();
            var out = document.createElement('canvas');
            out.width = 512;
            out.height = 512;
            paint(out.getContext('2d'), 512, 512 / CIRCLE);
            out.toBlob(function (blob) {
                if (!blob) {
                    form.submit();
                    return;
                }
                var ext = state.type === 'image/png' ? 'png' : 'jpg';
                var dt = new DataTransfer();
                dt.items.add(new File([blob], 'foto-profil.' + ext, { type: state.type }));
                input.files = dt.files;
                form.submit();
            }, state.type, 0.92);
        });
    }
})();
