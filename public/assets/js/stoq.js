(function () {
    // 0. Dark / Light Theme Toggle
    var themeBtn = document.getElementById('stoqThemeToggle');
    if (themeBtn) {
        var syncThemeAria = function () {
            var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            themeBtn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
        };
        syncThemeAria();
        themeBtn.addEventListener('click', function () {
            var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            var next = isDark ? 'light' : 'dark';
            if (next === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
            } else {
                document.documentElement.removeAttribute('data-theme');
            }
            try { localStorage.setItem('stoq_theme', next); } catch (e) {}
            syncThemeAria();
        });
    }

    // 1. Mobile Sidebar Drawer Toggle
    var sidebar  = document.getElementById('appSidebar');
    var backdrop = document.getElementById('appSidebarBackdrop');
    var toggle   = document.getElementById('appSidebarToggle');
    var closeBtn = document.getElementById('appSidebarClose');

    function setSidebarOpen(open) {
        if (!sidebar || !backdrop || !toggle) return;
        sidebar.classList.toggle('is-open', open);
        backdrop.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    if (toggle) {
        toggle.addEventListener('click', function () {
            setSidebarOpen(!sidebar.classList.contains('is-open'));
        });
    }
    if (closeBtn) {
        closeBtn.addEventListener('click', function () { setSidebarOpen(false); });
    }
    if (backdrop) {
        backdrop.addEventListener('click', function () { setSidebarOpen(false); });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar && sidebar.classList.contains('is-open')) {
            setSidebarOpen(false);
        }
    });

    // Swipe right anywhere on page (excluding horizontal scrollers/inputs) to open sidebar, swipe left to close
    (function () {
        var touchStartX = 0;
        var touchStartY = 0;
        var touchStartTime = 0;
        var ignoreSwipe = false;

        document.addEventListener('touchstart', function (e) {
            if (!e.touches || e.touches.length !== 1 || window.innerWidth > 1024) return;
            var t = e.touches[0];
            touchStartX = t.clientX;
            touchStartY = t.clientY;
            touchStartTime = Date.now();
            var isOpen = sidebar && sidebar.classList.contains('is-open');
            ignoreSwipe = !isOpen && touchStartX > 48 && !!e.target.closest('.table-wrap, .stoq-inv-folders, .stoq-tab-nav, .stoq-bottom-nav-track, input, select, textarea');
        }, { passive: true });

        document.addEventListener('touchend', function (e) {
            if (ignoreSwipe || !e.changedTouches || e.changedTouches.length !== 1 || window.innerWidth > 1024) return;
            if (Date.now() - touchStartTime > 500) return;
            var t = e.changedTouches[0];
            var dx = t.clientX - touchStartX;
            var dy = t.clientY - touchStartY;
            if (Math.abs(dx) < 56 || Math.abs(dx) < Math.abs(dy) * 1.5) return;

            var isOpen = sidebar && sidebar.classList.contains('is-open');
            if (dx > 56 && !isOpen) {
                setSidebarOpen(true);
            } else if (dx < -56 && isOpen) {
                setSidebarOpen(false);
            }
        }, { passive: true });
    })();

    // 2. Bottom Nav Scroll Position Persistence (Salpur Admin pattern)
    var track = document.getElementById('stoqBottomNavTrack');
    if (track) {
        var storageKey = 'stoq_mobile_nav_scroll_exact';

        function restoreScroll() {
            var saved = sessionStorage.getItem(storageKey);
            if (saved !== null) {
                track.scrollLeft = parseInt(saved, 10);
            } else {
                var activeSlot = track.querySelector('.stoq-bottom-nav-slot.is-active');
                if (activeSlot) {
                    activeSlot.scrollIntoView({ behavior: 'instant', block: 'nearest', inline: 'nearest' });
                }
            }
        }

        function saveScroll() {
            sessionStorage.setItem(storageKey, String(track.scrollLeft));
        }

        restoreScroll();
        var scrollTimer = null;
        track.addEventListener('scroll', function () {
            if (scrollTimer) clearTimeout(scrollTimer);
            scrollTimer = setTimeout(saveScroll, 150);
        }, { passive: true });
        track.querySelectorAll('a.stoq-bottom-nav-slot').forEach(function (link) {
            link.addEventListener('click', saveScroll);
        });
        window.addEventListener('beforeunload', saveScroll);
    }

    // 3. Global Responsive Modal / Mobile Bottom-Sheet Controller
    function openStoqModal(id) {
        var el = document.getElementById(id);
        if (!el) return;
        el.classList.add('is-open');
        document.body.style.overflow = 'hidden';
        var firstInput = el.querySelector('input:not([type="hidden"]), select, textarea');
        if (firstInput) {
            setTimeout(function () { firstInput.focus(); }, 60);
        }
    }

    function closeStoqModal(el) {
        if (!el) return;
        el.classList.remove('is-open');
        if (!document.querySelector('.stoq-modal-backdrop.is-open') && !document.querySelector('.stoq-drawer-backdrop.is-open')) {
            document.body.style.overflow = '';
        }
    }

    window.stoqModal = {
        open: openStoqModal,
        close: function (id) { closeStoqModal(document.getElementById(id)); }
    };

    // Right-Side Slide-Over Detail Drawer
    var drawerBackdrop  = document.getElementById('stoqDetailDrawerBackdrop');
    var drawerTitleEl   = document.getElementById('stoqDetailDrawerTitle');
    var drawerBodyEl    = document.getElementById('stoqDetailDrawerBody');
    var drawerCloseBtn  = document.getElementById('stoqDetailDrawerClose');
    var drawerAbort     = null;
    var activeDrawerUrl = null;
    var activeDrawerTitle = 'Detail';

    function clearDrawerPortals() {
        document.querySelectorAll('.stoq-modal-backdrop[data-drawer-portal="1"]').forEach(function (m) {
            m.remove();
        });
    }

    function closeDetailDrawer() {
        if (!drawerBackdrop) return;
        if (drawerAbort) {
            drawerAbort.abort();
            drawerAbort = null;
        }
        drawerBackdrop.classList.remove('is-open');
        drawerBackdrop.setAttribute('aria-hidden', 'true');
        clearDrawerPortals();
        activeDrawerUrl = null;
        if (drawerBodyEl) drawerBodyEl.innerHTML = '';
        if (!document.querySelector('.stoq-modal-backdrop.is-open')) {
            document.body.style.overflow = '';
        }
    }

    async function openDetailDrawer(url, title) {
        if (!drawerBackdrop || !drawerBodyEl) {
            window.location.href = url;
            return;
        }
        if (drawerAbort) {
            drawerAbort.abort();
        }
        drawerAbort = new AbortController();

        clearDrawerPortals();
        activeDrawerUrl   = url;
        activeDrawerTitle = title || 'Detail';
        if (drawerTitleEl) drawerTitleEl.textContent = activeDrawerTitle;
        drawerBodyEl.innerHTML = '<div class="stoq-drawer-loading">Memuat detail...</div>';
        drawerBackdrop.classList.add('is-open');
        drawerBackdrop.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';

        try {
            var res = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: drawerAbort.signal
            });
            if (!res.ok) {
                throw new Error('HTTP ' + res.status);
            }
            var html = await res.text();
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var content = doc.querySelector('main.app-content');
            if (!content) {
                window.location.href = url;
                return;
            }

            // Hapus tombol "Kembali" di header karena sudah ada tombol tutup drawer
            content.querySelectorAll('.page-header a.btn').forEach(function (link) {
                if (link.textContent.trim().toLowerCase() === 'kembali') {
                    link.remove();
                }
            });

            // Portal modal di dalam konten ke document.body agar position:fixed tetap full viewport
            content.querySelectorAll('.stoq-modal-backdrop').forEach(function (modal) {
                if (modal.id && document.getElementById(modal.id)) {
                    document.getElementById(modal.id).remove();
                }
                modal.setAttribute('data-drawer-portal', '1');
                document.body.appendChild(modal);
            });

            var scripts = Array.from(content.querySelectorAll('script'));
            scripts.forEach(function (s) { s.remove(); });

            drawerBodyEl.innerHTML = content.innerHTML;
            drawerBodyEl.scrollTop = 0;

            scripts.forEach(function (oldScript) {
                var newScript = document.createElement('script');
                newScript.textContent = oldScript.textContent;
                drawerBodyEl.appendChild(newScript);
            });
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            drawerBodyEl.innerHTML = '<div class="alert alert-error">Gagal memuat detail. <a href="' + url + '">Buka halaman penuh</a></div>';
        }
    }

    window.stoqDrawer = {
        open: openDetailDrawer,
        close: closeDetailDrawer
    };

    if (drawerCloseBtn) {
        drawerCloseBtn.addEventListener('click', closeDetailDrawer);
    }
    if (drawerBackdrop) {
        drawerBackdrop.addEventListener('click', function (e) {
            if (e.target === drawerBackdrop) {
                closeDetailDrawer();
            }
        });
    }

    document.addEventListener('click', function (e) {
        var drawerTrigger = e.target.closest('[data-detail-drawer]');
        if (drawerTrigger) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            e.preventDefault();
            setSidebarOpen(false);
            openDetailDrawer(
                drawerTrigger.getAttribute('href'),
                drawerTrigger.getAttribute('data-drawer-title') || 'Detail'
            );
            return;
        }

        var txTrigger = e.target.closest('[data-tx-modal]');
        if (txTrigger && typeof window.openStockTxModal === 'function') {
            e.preventDefault();
            setSidebarOpen(false);
            window.openStockTxModal(txTrigger.getAttribute('data-tx-modal'));
            return;
        }

        if (e.target.closest('[data-ask-agent]') && document.getElementById('geminiSetup')) {
            e.preventDefault();
            openStoqModal('geminiSetup');
            return;
        }

        var openTrigger = e.target.closest('[data-modal-open]');
        if (openTrigger) {
            e.preventDefault();
            setSidebarOpen(false);
            openStoqModal(openTrigger.getAttribute('data-modal-open'));
            return;
        }

        var closeTrigger = e.target.closest('[data-modal-close]');
        if (closeTrigger) {
            e.preventDefault();
            closeStoqModal(closeTrigger.closest('.stoq-modal-backdrop'));
            return;
        }

        if (e.target.classList && e.target.classList.contains('stoq-modal-backdrop')) {
            closeStoqModal(e.target);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            var openModals = document.querySelectorAll('.stoq-modal-backdrop.is-open');
            if (openModals.length > 0) {
                closeStoqModal(openModals[openModals.length - 1]);
            } else if (drawerBackdrop && drawerBackdrop.classList.contains('is-open')) {
                closeDetailDrawer();
            }
        }
    });

    // Re-open modal automatically if server-side validation failed (non-AJAX fallback)
    var pendingModalId = sessionStorage.getItem('stoq_pending_modal');
    if (pendingModalId) {
        sessionStorage.removeItem('stoq_pending_modal');
        if (document.querySelector('.field-error, .alert-error')) {
            openStoqModal(pendingModalId);
        }
    }

    // 4. Auto-open create modal via ?open=create
    var urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('open') === 'create') {
        var createModal = document.querySelector('.stoq-modal-backdrop[id^="modalCreate"]');
        if (createModal) {
            openStoqModal(createModal.id);
            urlParams.delete('open');
            var cleanUrl = window.location.pathname + (urlParams.toString() ? '?' + urlParams.toString() : '');
            window.history.replaceState({}, '', cleanUrl);
        }
    }

    // 5. AJAX Submission for Modal Forms & Global Confirmation Modal
    var pendingConfirmForm = null;
    var confirmMessageEl = document.getElementById('modalGlobalConfirmMessage');
    var confirmAcceptBtn = document.getElementById('modalGlobalConfirmBtn');

    function syncTokensFromDoc(doc) {
        var newCsrf = doc.querySelector('input[name="csrf_test_name"]');
        if (newCsrf && newCsrf.value) {
            document.querySelectorAll('input[name="csrf_test_name"]').forEach(function (inp) {
                inp.value = newCsrf.value;
            });
        }
        var newFormToken = doc.querySelector('input[name="form_submission_token"]');
        if (newFormToken && newFormToken.value) {
            document.querySelectorAll('input[name="form_submission_token"]').forEach(function (inp) {
                inp.value = newFormToken.value;
            });
        }
    }

    // Top-Center Toast Notifications
    var toastContainer = document.getElementById('stoqToastContainer');

    function showToast(message, type, duration) {
        if (!toastContainer || !message) return;
        var kind = (type === 'error' || type === 'warning' || type === 'success') ? type : 'success';
        var toast = document.createElement('div');
        toast.className = 'stoq-toast stoq-toast--' + kind;
        toast.setAttribute('role', kind === 'error' ? 'alert' : 'status');

        var textSpan = document.createElement('span');
        textSpan.textContent = String(message).trim();
        toast.appendChild(textSpan);

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'stoq-toast-close';
        closeBtn.setAttribute('aria-label', 'Tutup pesan');
        closeBtn.innerHTML = '&times;';
        toast.appendChild(closeBtn);

        toastContainer.appendChild(toast);
        requestAnimationFrame(function () {
            toast.classList.add('is-visible');
        });

        var removed = false;
        function dismiss() {
            if (removed) return;
            removed = true;
            toast.classList.remove('is-visible');
            setTimeout(function () {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
            }, 240);
        }

        closeBtn.addEventListener('click', dismiss);
        setTimeout(dismiss, duration || 3500);
    }

    window.stoqToast = { show: showToast };

    if (toastContainer) {
        if (toastContainer.dataset.error) showToast(toastContainer.dataset.error, 'error', 4500);
        if (toastContainer.dataset.warning) showToast(toastContainer.dataset.warning, 'warning');
        if (toastContainer.dataset.success) showToast(toastContainer.dataset.success, 'success');
    }

    function replaceMainContentFromDoc(doc) {
        var mainEl = document.querySelector('main.app-content');
        var newMain = doc.querySelector('main.app-content');
        if (!mainEl || !newMain) return false;

        var scripts = Array.from(newMain.querySelectorAll('script'));
        scripts.forEach(function (s) { s.remove(); });

        mainEl.innerHTML = newMain.innerHTML;

        scripts.forEach(function (oldScript) {
            var newScript = document.createElement('script');
            newScript.textContent = oldScript.textContent;
            mainEl.appendChild(newScript);
        });
        return true;
    }

    async function submitFormAjax(form, modalBackdrop) {
        sessionStorage.removeItem('stoq_pending_modal');
        sessionStorage.removeItem('stoq_pending_tx_type');

        var submitBtns = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
        submitBtns.forEach(function (btn) {
            btn.disabled = true;
            if (btn.tagName === 'BUTTON') {
                if (!btn.dataset.origText) btn.dataset.origText = btn.textContent;
                btn.textContent = 'Menyimpan...';
            }
        });

        try {
            var res = await fetch(form.action, {
                method: (form.method || 'POST').toUpperCase(),
                body: new FormData(form),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var html = await res.text();
            var doc = new DOMParser().parseFromString(html, 'text/html');
            syncTokensFromDoc(doc);

            var docToastEl = doc.getElementById('stoqToastContainer');
            var docErrMsg = docToastEl && docToastEl.dataset ? (docToastEl.dataset.error || '') : '';
            var docErrAlert = doc.querySelector('.alert-error');
            var docFieldErrors = Array.from(doc.querySelectorAll('.field-error'));

            if (docErrMsg !== '' || docErrAlert || docFieldErrors.length > 0) {
                var errMessages = [];
                if (docErrMsg.trim() !== '') {
                    errMessages.push(docErrMsg.trim());
                }
                if (docErrAlert && docErrAlert.textContent.trim() !== '' && errMessages.indexOf(docErrAlert.textContent.trim()) === -1) {
                    errMessages.push(docErrAlert.textContent.trim());
                }
                docFieldErrors.forEach(function (fe) {
                    var t = fe.textContent.trim();
                    if (t !== '' && errMessages.indexOf(t) === -1) {
                        errMessages.push(t);
                    }
                });
                var combinedErr = errMessages.join(' ');
                if (combinedErr !== '') {
                    showToast(combinedErr, 'error', 4500);
                }
                if (modalBackdrop && combinedErr !== '') {
                    modalBackdrop.querySelectorAll('.stoq-modal-ajax-error').forEach(function (el) { el.remove(); });
                    var bodyEl = modalBackdrop.querySelector('.stoq-modal-body') || modalBackdrop.querySelector('form') || modalBackdrop;
                    var errBox = document.createElement('div');
                    errBox.className = 'alert alert-error stoq-modal-ajax-error';
                    errBox.setAttribute('role', 'alert');
                    errBox.textContent = combinedErr;
                    bodyEl.insertBefore(errBox, bodyEl.firstChild);
                }
                return;
            }

            if (modalBackdrop) {
                closeStoqModal(modalBackdrop);
            }

            if (docToastEl && docToastEl.dataset) {
                if (docToastEl.dataset.warning) showToast(docToastEl.dataset.warning, 'warning');
                if (docToastEl.dataset.success) showToast(docToastEl.dataset.success, 'success');
            }

            var isDrawerOpen = drawerBackdrop && drawerBackdrop.classList.contains('is-open');

            if (isDrawerOpen && activeDrawerUrl) {
                var targetDrawerUrl = res.url && res.url.indexOf(window.location.origin) === 0 ? res.url : activeDrawerUrl;
                await openDetailDrawer(targetDrawerUrl, activeDrawerTitle);
                var bgRes = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (bgRes.ok) {
                    var bgDoc = new DOMParser().parseFromString(await bgRes.text(), 'text/html');
                    syncTokensFromDoc(bgDoc);
                    replaceMainContentFromDoc(bgDoc);
                }
            } else {
                var resPath = '';
                try { resPath = new URL(res.url, window.location.origin).pathname; } catch (ex) {}
                if (resPath === window.location.pathname) {
                    replaceMainContentFromDoc(doc);
                } else {
                    var listRes = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (listRes.ok) {
                        var listDoc = new DOMParser().parseFromString(await listRes.text(), 'text/html');
                        syncTokensFromDoc(listDoc);
                        replaceMainContentFromDoc(listDoc);
                    } else {
                        window.location.reload();
                    }
                }
            }
        } catch (err) {
            form.submit();
        } finally {
            submitBtns.forEach(function (btn) {
                btn.disabled = false;
                if (btn.tagName === 'BUTTON' && btn.dataset.origText) {
                    btn.textContent = btn.dataset.origText;
                }
            });
        }
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM') return;

        var msg = form.getAttribute ? form.getAttribute('data-confirm') : null;
        if (msg) {
            e.preventDefault();
            pendingConfirmForm = form;
            if (confirmMessageEl) {
                confirmMessageEl.textContent = msg;
            }
            openStoqModal('modalGlobalConfirm');
            return;
        }

        var modalBackdrop = form.closest ? form.closest('.stoq-modal-backdrop') : null;
        if (modalBackdrop && (form.method || 'GET').toUpperCase() === 'POST' && !form.hasAttribute('data-no-ajax')) {
            e.preventDefault();
            submitFormAjax(form, modalBackdrop);
        }
    });

    if (confirmAcceptBtn) {
        confirmAcceptBtn.addEventListener('click', function () {
            if (pendingConfirmForm) {
                var f = pendingConfirmForm;
                pendingConfirmForm = null;
                f.removeAttribute('data-confirm');
                closeStoqModal(document.getElementById('modalGlobalConfirm'));
                var mb = f.closest ? f.closest('.stoq-modal-backdrop') : null;
                if (mb || (f.closest && f.closest('.stoq-drawer-body'))) {
                    submitFormAjax(f, mb);
                } else {
                    f.submit();
                }
            }
        });
    }
    // Live Search & Single-Input Filter with Debounce
    (function () {
        var forms = document.querySelectorAll('form[data-live-filter]');
        if (!forms.length) return;

        forms.forEach(function (form) {
            var timer = null;
            var abortCtrl = null;
            var lastUrl = '';

            function buildUrl() {
                var url = new URL(form.getAttribute('action') || window.location.pathname, window.location.origin);
                var fd = new FormData(form);
                fd.forEach(function (val, key) {
                    var str = String(val).trim();
                    if (str !== '') {
                        url.searchParams.set(key, str);
                    }
                });
                return url.toString();
            }

            async function runLiveFetch() {
                var targetUrl = buildUrl();
                if (targetUrl === lastUrl) return;
                lastUrl = targetUrl;

                if (abortCtrl) abortCtrl.abort();
                abortCtrl = new AbortController();

                try {
                    var res = await fetch(targetUrl, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        signal: abortCtrl.signal
                    });
                    if (!res.ok) return;

                    var html = await res.text();
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var currentRegions = document.querySelectorAll('[data-live-results]');
                    var nextRegions = doc.querySelectorAll('[data-live-results]');

                    currentRegions.forEach(function (region, idx) {
                        var key = region.getAttribute('data-live-results');
                        var match = key
                            ? doc.querySelector('[data-live-results="' + key + '"]')
                            : nextRegions[idx];
                        if (match) {
                            region.innerHTML = match.innerHTML;
                        }
                    });

                    window.history.replaceState(null, '', targetUrl);
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                }
            }

            function scheduleFetch(delay) {
                if (timer) clearTimeout(timer);
                timer = setTimeout(runLiveFetch, delay);
            }

            form.querySelectorAll('input[type="search"], input[type="text"]').forEach(function (input) {
                input.addEventListener('input', function () { scheduleFetch(350); });
                input.addEventListener('search', function () { scheduleFetch(50); });
            });

            form.querySelectorAll('select').forEach(function (sel) {
                sel.addEventListener('change', function () { scheduleFetch(0); });
            });

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                if (timer) clearTimeout(timer);
                runLiveFetch();
            });
        });
    })();

    // PWA install prompt: Owner & Super Admin screens carry the button
    (function () {
        var installBtn = document.getElementById('appInstalPwa');
        if (!installBtn) return;

        var label = installBtn.querySelector('.app-instal-pwa-label');
        var deferredPrompt = null;

        function notify(message, type) {
            if (window.stoqToast && typeof window.stoqToast.show === 'function') {
                window.stoqToast.show(message, type || 'success', 5000);
            }
        }

        function isStandalone() {
            return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
                window.navigator.standalone === true;
        }

        function markInstalled() {
            installBtn.classList.remove('is-ready');
            installBtn.classList.add('is-installed');
            installBtn.setAttribute('disabled', 'disabled');
            installBtn.setAttribute('aria-label', 'Agenstok sudah terpasang di perangkat ini');
            if (label) label.textContent = 'Aplikasi terpasang';
        }

        // Already running as an installed app: no need to offer it again.
        if (isStandalone()) {
            markInstalled();
            return;
        }

        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferredPrompt = e;
            installBtn.removeAttribute('disabled');
            installBtn.classList.add('is-ready');
            installBtn.setAttribute('aria-label', 'Pasang Agenstok sekarang');
            if (label) label.textContent = 'Pasang Aplikasi';
        });

        window.addEventListener('appinstalled', function () {
            deferredPrompt = null;
            markInstalled();
            notify('Agenstok berhasil dipasang di perangkat ini.', 'success');
        });

        installBtn.addEventListener('click', function () {
            if (installBtn.classList.contains('is-installed')) return;

            var prompt = deferredPrompt;
            if (!prompt) {
                var isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);
                notify(
                    isIos
                        ? 'Di iPhone/iPad: buka tombol Bagikan, lalu pilih "Tambahkan ke Layar Utama".'
                        : 'Browser ini belum menawarkan instalasi otomatis. Buka menu browser lalu pilih "Install aplikasi" / "Pasang Agenstok".',
                    'warning'
                );
                return;
            }

            // The captured event can only be used once.
            deferredPrompt = null;
            installBtn.classList.remove('is-ready');
            if (label) label.textContent = 'Pasang di Perangkat';

            prompt.prompt();
            prompt.userChoice.then(function (choice) {
                if (choice && choice.outcome === 'accepted') {
                    notify('Agenstok berhasil dipasang di perangkat ini.', 'success');
                } else {
                    notify('Instalasi dibatalkan. Tombol ini bisa dicoba lagi nanti.', 'warning');
                }
            }).catch(function () {
                notify('Instalasi tidak dapat dilanjutkan. Coba lagi dari menu browser.', 'warning');
            });
        });
    })();

    // Kartu usulan restock agen: hitung ulang pratinjau dampak & total saat jumlah diubah.
    (function initAgentRestockCards() {
        function fmt(n) {
            return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 1 });
        }
        document.querySelectorAll('[data-restock-form]').forEach(function (form) {
            var rows = Array.from(form.querySelectorAll('[data-restock-row]'));
            var totalEl = form.querySelector('[data-total]');
            var submitBtn = document.querySelector('button[form="' + form.id + '"]');

            function refresh() {
                var total = 0;
                var selected = 0;
                rows.forEach(function (row) {
                    var check = row.querySelector('input[type="checkbox"]');
                    var input = row.querySelector('input[type="number"]');
                    var impact = row.querySelector('[data-impact]');
                    var available = parseFloat(row.getAttribute('data-available')) || 0;
                    var avg = parseFloat(row.getAttribute('data-avg')) || 0;
                    var price = parseFloat(row.getAttribute('data-price')) || 0;
                    var unit = row.getAttribute('data-unit') || '';
                    var qty = parseFloat(input.value);
                    if (isNaN(qty) || qty < 0) qty = 0;

                    row.classList.toggle('is-off', !check.checked);
                    input.disabled = !check.checked;
                    if (check.checked) {
                        selected++;
                        total += qty * price;
                    }
                    if (impact) {
                        var after = available + (check.checked ? qty : 0);
                        var text = 'Stok ' + fmt(available) + ' → ' + fmt(after) + ' ' + unit;
                        if (avg > 0) text += ' · cukup ' + fmt(available / avg) + ' → ' + fmt(after / avg) + ' hari';
                        impact.textContent = text;
                    }
                });
                if (totalEl) totalEl.textContent = 'Rp ' + Math.round(total).toLocaleString('id-ID');
                if (submitBtn) {
                    submitBtn.textContent = selected > 0 ? 'Buat pesanan (' + selected + ' produk)' : 'Pilih produk dulu';
                    submitBtn.disabled = selected === 0;
                }
            }

            rows.forEach(function (row) {
                row.querySelectorAll('input').forEach(function (el) {
                    el.addEventListener('input', refresh);
                    el.addEventListener('change', refresh);
                });
            });
            refresh();
        });
    })();

    (function initAiAssistant() {
        var openBtn = document.getElementById('stoqAiOpenBtn');
        var backdrop = document.getElementById('stoqAiDrawerBackdrop');
        var closeBtn = document.getElementById('stoqAiDrawerClose');
        var form = document.getElementById('stoqAiForm');
        var input = document.getElementById('stoqAiInput');
        var sendBtn = document.getElementById('stoqAiSendBtn');
        var messagesEl = document.getElementById('stoqAiMessages');
        var csrfInput = document.getElementById('stoqAiCsrfInput');
        var newSessionBtn = document.getElementById('stoqAiNewSessionBtn');
        var historyToggleBtn = document.getElementById('stoqAiHistoryToggleBtn');
        var historyPanel = document.getElementById('stoqAiHistoryPanel');
        var bodyEl = document.querySelector('.stoq-ai-body') || document.getElementById('stoqAiWorkspaceChat');

        if (!form || !input || !messagesEl) return;

        // Kolom chat tumbuh mengikuti isi (maks. sekitar 5 baris, lalu scroll),
        // supaya perintah panjang tetap terbaca utuh, tidak bergeser ke samping.
        function autoGrowInput() {
            input.style.height = 'auto';
            input.style.height = Math.min(input.scrollHeight, 148) + 'px';
        }
        input.addEventListener('input', autoGrowInput);
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                if (form.requestSubmit) form.requestSubmit();
                else form.dispatchEvent(new Event('submit', { cancelable: true }));
            }
        });
        autoGrowInput();

        function emitAiEvent(detail) {
            window.dispatchEvent(new CustomEvent('agenstok:ai-event', { detail: detail }));
        }

        function notify(message, type) {
            if (window.stoqToast && typeof window.stoqToast.show === 'function') {
                window.stoqToast.show(message, type || 'success', 5000);
            }
        }

        var tenantKey = (bodyEl && bodyEl.getAttribute('data-ai-tenant')) || 'default';
        var storageKey = 'stoq_ai_session_' + tenantKey;
        var currentSessionUuid = localStorage.getItem(storageKey) || '';
        var initialized = false;
        var busy = false;

        function setCurrentSession(uuid) {
            currentSessionUuid = uuid || '';
            if (currentSessionUuid) {
                localStorage.setItem(storageKey, currentSessionUuid);
            } else {
                localStorage.removeItem(storageKey);
            }
        }

        function renderWelcomeMessage() {
            messagesEl.innerHTML = '';
            appendMsg('Halo! Saya Asisten AI Agenstok. Tanyakan apa saja tentang stok barang, stok menipis, kartu stok, atau buat draft transaksi.', 'bot');
        }

        async function loadSessionsList() {
            if (!historyPanel) return;
            try {
                var res = await fetch('/api/ai/sessions', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                var data = await res.json().catch(function () { return {}; });
                if (data.csrf_hash && csrfInput) csrfInput.value = data.csrf_hash;

                var list = Array.isArray(data.sessions) ? data.sessions : [];
                historyPanel.innerHTML = '';

                if (list.length === 0) {
                    var empty = document.createElement('div');
                    empty.className = 'stoq-ai-history-empty';
                    empty.textContent = 'Belum ada riwayat percakapan.';
                    historyPanel.appendChild(empty);
                    return;
                }

                list.forEach(function (sess) {
                    var row = document.createElement('div');
                    row.className = 'stoq-ai-history-item' + (sess.uuid === currentSessionUuid ? ' is-active' : '');

                    var selectBtn = document.createElement('button');
                    selectBtn.type = 'button';
                    selectBtn.className = 'stoq-ai-history-select';
                    selectBtn.textContent = sess.title || 'Percakapan';
                    selectBtn.title = sess.title || '';
                    selectBtn.addEventListener('click', function () {
                        loadSession(sess.uuid);
                        if (historyPanel && historyToggleBtn) {
                            historyPanel.hidden = true;
                            historyToggleBtn.setAttribute('aria-expanded', 'false');
                        }
                    });

                    var delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'stoq-ai-history-del';
                    delBtn.setAttribute('aria-label', 'Hapus sesi');
                    delBtn.innerHTML = '&times;';
                    delBtn.addEventListener('click', function () {
                        deleteSession(sess.uuid);
                    });

                    row.appendChild(selectBtn);
                    row.appendChild(delBtn);
                    historyPanel.appendChild(row);
                });
            } catch (e) {
                // Abaikan error load daftar riwayat
            }
        }

        async function loadSession(uuid) {
            if (!uuid) {
                setCurrentSession('');
                renderWelcomeMessage();
                return;
            }
            try {
                var res = await fetch('/api/ai/sessions/' + encodeURIComponent(uuid), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                var data = await res.json().catch(function () { return {}; });
                if (data.csrf_hash && csrfInput) csrfInput.value = data.csrf_hash;

                if (!res.ok || !data.ok) {
                    setCurrentSession('');
                    renderWelcomeMessage();
                    return;
                }

                setCurrentSession(uuid);
                messagesEl.innerHTML = '';
                var msgs = Array.isArray(data.messages) ? data.messages : [];
                if (msgs.length === 0) {
                    renderWelcomeMessage();
                } else {
                    msgs.forEach(function (m) {
                        var isUser = m.role === 'user';
                        var trace = !isUser && m.meta ? buildStepsTrace(m.meta.steps, false) : null;
                        if (trace) messagesEl.appendChild(trace);
                        appendMsg(m.content || '', isUser ? 'user' : 'bot');
                        if (!isUser && m.plan) renderPlanCard(m.plan);
                    });
                }
                loadSessionsList();
            } catch (e) {
                renderWelcomeMessage();
            }
        }

        async function createNewSession() {
            if (busy) return;
            try {
                var headers = { 'X-Requested-With': 'XMLHttpRequest' };
                if (csrfInput && csrfInput.value) headers['X-CSRF-TOKEN'] = csrfInput.value;

                var res = await fetch('/api/ai/sessions', { method: 'POST', headers: headers });
                var data = await res.json().catch(function () { return {}; });
                if (data.csrf_hash && csrfInput) csrfInput.value = data.csrf_hash;

                if (res.ok && data.ok && data.session && data.session.uuid) {
                    setCurrentSession(data.session.uuid);
                    renderWelcomeMessage();
                    loadSessionsList();
                    input.focus();
                }
            } catch (e) {
                notify('Gagal membuat sesi baru.', 'error');
            }
        }

        async function deleteSession(uuid) {
            if (busy || !uuid) return;
            try {
                var headers = { 'X-Requested-With': 'XMLHttpRequest' };
                if (csrfInput && csrfInput.value) headers['X-CSRF-TOKEN'] = csrfInput.value;

                var res = await fetch('/api/ai/sessions/' + encodeURIComponent(uuid), {
                    method: 'DELETE',
                    headers: headers
                });
                var data = await res.json().catch(function () { return {}; });
                if (data.csrf_hash && csrfInput) csrfInput.value = data.csrf_hash;

                if (res.ok && data.ok) {
                    if (uuid === currentSessionUuid) {
                        setCurrentSession('');
                        renderWelcomeMessage();
                    }
                    loadSessionsList();
                }
            } catch (e) {
                notify('Gagal menghapus sesi.', 'error');
            }
        }

        var initPromise = null;
        function ensureChatInitialized() {
            if (initialized) return initPromise;
            initialized = true;
            if (currentSessionUuid) {
                initPromise = loadSession(currentSessionUuid);
            } else {
                loadSessionsList();
                initPromise = Promise.resolve();
            }
            return initPromise;
        }

        function openDrawer() {
            if (!backdrop) return;
            backdrop.classList.add('is-open');
            backdrop.setAttribute('aria-hidden', 'false');
            ensureChatInitialized();
            setTimeout(function () { input.focus(); }, 120);
        }

        function closeDrawer() {
            backdrop.classList.remove('is-open');
            backdrop.setAttribute('aria-hidden', 'true');
        }

        function escapeHtml(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function formatInlineMd(escaped) {
            return escaped
                .replace(/`([^`\n]+)`/g, '<code>$1</code>')
                .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
                .replace(/(^|[^*])\*([^*\n]+)\*(?!\*)/g, '$1<em>$2</em>');
        }

        function renderMarkdownSafe(raw) {
            var lines = String(raw || '').replace(/\r\n/g, '\n').split('\n');
            var html = [];
            var listType = null;

            function closeList() {
                if (listType) {
                    html.push('</' + listType + '>');
                    listType = null;
                }
            }

            for (var i = 0; i < lines.length; i++) {
                var line = lines[i];
                var trimmed = line.trim();

                if (trimmed === '') {
                    closeList();
                    continue;
                }

                var olMatch = trimmed.match(/^(\d+)\.\s+(.*)$/);
                var ulMatch = trimmed.match(/^[-*]\s+(.*)$/);
                var hMatch = trimmed.match(/^#{1,3}\s+(.*)$/);

                if (olMatch) {
                    if (listType !== 'ol') {
                        closeList();
                        listType = 'ol';
                        html.push('<ol>');
                    }
                    html.push('<li>' + formatInlineMd(escapeHtml(olMatch[2])) + '</li>');
                } else if (ulMatch) {
                    if (listType !== 'ul') {
                        closeList();
                        listType = 'ul';
                        html.push('<ul>');
                    }
                    html.push('<li>' + formatInlineMd(escapeHtml(ulMatch[1])) + '</li>');
                } else if (hMatch) {
                    closeList();
                    html.push('<div class="stoq-ai-h">' + formatInlineMd(escapeHtml(hMatch[1])) + '</div>');
                } else {
                    closeList();
                    html.push('<p>' + formatInlineMd(escapeHtml(trimmed)) + '</p>');
                }
            }
            closeList();

            return html.join('');
        }

        function formatQty(n) {
            return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 2 });
        }

        function buildEditableItems(items, confirmBtn) {
            var el = document.createElement('div');
            el.className = 'stoq-ai-edit';
            var rows = [];

            var totalEl = document.createElement('div');
            totalEl.className = 'stoq-ai-edit-total';

            function refresh() {
                var count = 0;
                var cost = 0;
                rows.forEach(function (r) {
                    r.row.classList.toggle('is-off', !r.check.checked);
                    if (!r.check.checked) return;
                    count++;
                    var q = parseFloat(r.input.value);
                    if (!isNaN(q) && q > 0) cost += q * (r.item.purchase_price || 0);
                });
                confirmBtn.textContent = count > 0 ? 'Buat pesanan (' + count + ' produk)' : 'Pilih produk dulu';
                confirmBtn.disabled = count === 0;
                totalEl.textContent = 'Estimasi biaya: Rp ' + Math.round(cost).toLocaleString('id-ID');
            }

            items.forEach(function (item) {
                var row = document.createElement('label');
                row.className = 'stoq-ai-edit-row';

                var check = document.createElement('input');
                check.type = 'checkbox';
                check.checked = true;
                check.setAttribute('aria-label', 'Pilih ' + item.name);
                row.appendChild(check);

                var info = document.createElement('div');
                info.className = 'stoq-ai-edit-info';
                var name = document.createElement('div');
                name.className = 'stoq-ai-edit-name';
                name.textContent = item.name + ' (' + item.sku + ')';
                info.appendChild(name);
                var meta = document.createElement('div');
                meta.className = 'stoq-ai-edit-meta';
                meta.textContent = 'Stok sekarang ' + formatQty(item.current_qty) + ' ' + item.unit_name +
                    (item.reason ? ' · ' + item.reason : '');
                info.appendChild(meta);
                row.appendChild(info);

                var qtyWrap = document.createElement('div');
                qtyWrap.className = 'stoq-ai-edit-qty';
                var input = document.createElement('input');
                input.type = 'number';
                input.className = 'form-control';
                input.min = item.allow_decimal ? '0.01' : '1';
                input.step = item.allow_decimal ? '0.01' : '1';
                input.value = String(item.qty);
                input.setAttribute('aria-label', 'Jumlah ' + item.name);
                qtyWrap.appendChild(input);
                var unit = document.createElement('span');
                unit.textContent = item.unit_name;
                qtyWrap.appendChild(unit);
                row.appendChild(qtyWrap);

                check.addEventListener('change', refresh);
                input.addEventListener('input', refresh);

                rows.push({ item: item, row: row, check: check, input: input });
                el.appendChild(row);
            });

            el.appendChild(totalEl);
            refresh();

            return {
                el: el,
                getItems: function () {
                    return rows.filter(function (r) { return r.check.checked; }).map(function (r) {
                        return { product_id: r.item.product_id, qty: parseFloat(r.input.value) };
                    });
                },
                validate: function () {
                    var bad = rows.find(function (r) {
                        if (!r.check.checked) return false;
                        var q = parseFloat(r.input.value);
                        return isNaN(q) || q <= 0 || (!r.item.allow_decimal && Math.floor(q) !== q);
                    });
                    if (bad) return 'Jumlah untuk ' + bad.item.name + ' harus lebih dari 0' + (bad.item.allow_decimal ? '.' : ' dan bilangan bulat.');
                    return '';
                },
                lock: function () {
                    rows.forEach(function (r) { r.check.disabled = true; r.input.disabled = true; });
                },
                unlock: function () {
                    rows.forEach(function (r) { r.check.disabled = false; r.input.disabled = false; });
                    refresh();
                }
            };
        }

        function appendActionCard(action, opts) {
            opts = opts || {};
            var card = document.createElement('div');
            card.className = 'stoq-ai-action-card';

            var titleEl = document.createElement('div');
            titleEl.className = 'stoq-ai-action-title';
            titleEl.textContent = action.title || 'Konfirmasi Aksi';
            card.appendChild(titleEl);

            if (Array.isArray(action.summary_lines) && action.summary_lines.length > 0) {
                var listEl = document.createElement('div');
                listEl.className = 'stoq-ai-action-lines';
                action.summary_lines.forEach(function (line) {
                    var p = document.createElement('div');
                    p.textContent = line;
                    listEl.appendChild(p);
                });
                card.appendChild(listEl);
            }

            var btns = document.createElement('div');
            btns.className = 'stoq-ai-action-btns';

            var confirmBtn = document.createElement('button');
            confirmBtn.type = 'button';
            confirmBtn.className = 'btn btn-primary btn-sm';
            confirmBtn.textContent = action.action_type === 'supplier_message' ? 'Kirim via WhatsApp' : 'Konfirmasi & Simpan';
            if (action.action_type === 'supplier_message') confirmBtn.classList.add('stoq-wa-send-btn');

            // Draft yang bisa disunting: pengguna memilih produk dan mengubah jumlah sebelum menyetujui.
            var editor = Array.isArray(action.editable_items) && action.editable_items.length > 0
                ? buildEditableItems(action.editable_items, confirmBtn)
                : null;
            if (editor) card.appendChild(editor.el);

            var cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'btn btn-outline btn-sm';
            cancelBtn.textContent = 'Batal';

            async function sendDecision(decision) {
                if (editor && decision === 'confirm') {
                    var invalid = editor.validate();
                    if (invalid) {
                        notify(invalid, 'error');
                        return;
                    }
                }
                confirmBtn.disabled = true;
                cancelBtn.disabled = true;
                if (editor) editor.lock();
                try {
                    var headers = {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    };
                    if (csrfInput && csrfInput.value) {
                        headers['X-CSRF-TOKEN'] = csrfInput.value;
                    }

                    var res = await fetch('/api/ai/confirm', {
                        method: 'POST',
                        headers: headers,
                        body: JSON.stringify({
                            token: action.token,
                            decision: decision,
                            session_uuid: currentSessionUuid,
                            items: editor && decision === 'confirm' ? editor.getItems() : undefined
                        })
                    });

                    var data = await res.json().catch(function () { return {}; });
                    if (data.csrf_hash && csrfInput) {
                        csrfInput.value = data.csrf_hash;
                    }
                    updateTraceStep(action.token, data.step_status, data.step_note);

                    btns.innerHTML = '';
                    var statusEl = document.createElement('div');
                    if (res.ok && data.ok) {
                        statusEl.className = 'stoq-ai-action-status is-ok';
                        statusEl.textContent = data.message || 'Berhasil diproses.';
                        if (data.link) {
                            var waLink = document.createElement('a');
                            waLink.href = data.link;
                            waLink.target = '_blank';
                            waLink.rel = 'noopener';
                            waLink.className = 'btn btn-sm stoq-wa-send-btn';
                            waLink.style.marginLeft = '8px';
                            waLink.textContent = 'Buka di WhatsApp';
                            statusEl.appendChild(waLink);
                        }
                        if (decision === 'confirm') {
                            notify(data.message || 'Data berhasil disimpan.', 'success');
                            emitAiEvent({
                                type: 'confirm:success',
                                action_type: data.action_type || action.action_type || '',
                                action_meta: data.action_meta || {},
                                message: data.message || ''
                            });
                        }
                    } else {
                        statusEl.className = 'stoq-ai-action-status is-err';
                        statusEl.textContent = data.error || 'Gagal memproses aksi.';
                    }
                    btns.appendChild(statusEl);
                    if (typeof opts.onDone === 'function') opts.onDone(decision, data);
                } catch (err) {
                    confirmBtn.disabled = false;
                    cancelBtn.disabled = false;
                    if (editor) editor.unlock();
                    notify('Koneksi ke server gagal saat konfirmasi.', 'error');
                }
            }

            confirmBtn.addEventListener('click', function () { sendDecision('confirm'); });
            cancelBtn.addEventListener('click', function () { sendDecision('cancel'); });

            btns.appendChild(confirmBtn);
            btns.appendChild(cancelBtn);
            card.appendChild(btns);
            (opts.container || messagesEl).appendChild(card);
            if (!opts.container) messagesEl.scrollTop = messagesEl.scrollHeight;
            return card;
        }

        // ===== Rencana kerja bertahap (task decomposition) =====
        var PLAN_STEP_ICONS = { pending: '', running: '', awaiting_approval: '⏸', done: '✓', skipped: '–', error: '!' };
        var PLAN_STEP_LABELS = {
            pending: 'Menunggu giliran',
            running: 'Sedang dikerjakan…',
            awaiting_approval: 'Menunggu persetujuan draft',
            done: 'Selesai',
            skipped: 'Dilewati',
            error: 'Gagal'
        };

        async function apiPost(url, body) {
            var headers = { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
            if (csrfInput && csrfInput.value) headers['X-CSRF-TOKEN'] = csrfInput.value;
            var res = await fetch(url, { method: 'POST', headers: headers, body: JSON.stringify(body || {}) });
            var data = await res.json().catch(function () { return {}; });
            if (data.csrf_hash && csrfInput) csrfInput.value = data.csrf_hash;
            return { res: res, data: data };
        }

        function el(tag, className, text) {
            var node = document.createElement(tag);
            if (className) node.className = className;
            if (text !== undefined && text !== null) node.textContent = text;
            return node;
        }

        function renderPlanCard(plan) {
            var card = el('div', 'stoq-plan');
            card.setAttribute('data-plan-uuid', plan.uuid);
            card._plan = plan;
            card._actionEls = {};
            card._skip = {};
            updatePlanCard(card, plan);
            messagesEl.appendChild(card);
            messagesEl.scrollTop = messagesEl.scrollHeight;
            return card;
        }

        function updatePlanCard(card, plan) {
            card._plan = plan;
            card.className = 'stoq-plan is-' + plan.status + (card._running ? ' is-busy' : '');
            card.innerHTML = '';

            var head = el('div', 'stoq-plan-head');
            head.appendChild(el('span', 'stoq-plan-kicker', 'Rencana kerja agen'));
            head.appendChild(el('span', 'stoq-plan-badge', plan.status_label || plan.status));
            card.appendChild(head);
            card.appendChild(el('div', 'stoq-plan-goal', plan.goal));

            var progress = plan.progress || { done: 0, total: plan.steps.length };
            if (plan.status !== 'proposed') {
                var bar = el('div', 'stoq-plan-progress');
                var track = el('div', 'stoq-plan-progress-track');
                var fill = el('span');
                fill.style.width = (progress.total > 0 ? Math.round(progress.done / progress.total * 100) : 0) + '%';
                track.appendChild(fill);
                bar.appendChild(track);
                bar.appendChild(el('span', 'stoq-plan-progress-text', progress.done + '/' + progress.total + ' langkah'));
                card.appendChild(bar);
            }

            var list = el('ol', 'stoq-plan-steps');
            plan.steps.forEach(function (step) {
                var li = el('li', 'stoq-plan-step is-' + step.status);
                var stepHead = el('div', 'stoq-plan-step-head');

                if (plan.status === 'proposed') {
                    var check = document.createElement('input');
                    check.type = 'checkbox';
                    check.checked = !card._skip[step.index];
                    check.setAttribute('aria-label', 'Jalankan langkah ' + (step.index + 1));
                    check.addEventListener('change', function () {
                        card._skip[step.index] = !check.checked;
                        li.classList.toggle('is-off', !check.checked);
                        refreshPlanButtons(card);
                    });
                    if (card._skip[step.index]) li.classList.add('is-off');
                    stepHead.appendChild(check);
                }

                var icon = el('span', 'stoq-plan-step-icon', PLAN_STEP_ICONS[step.status] || '');
                icon.setAttribute('aria-hidden', 'true');
                if (plan.status === 'proposed') icon.textContent = String(step.index + 1);
                stepHead.appendChild(icon);

                var titleWrap = el('div', 'stoq-plan-step-titlewrap');
                titleWrap.appendChild(el('div', 'stoq-plan-step-title', step.title));
                if (plan.status !== 'proposed') {
                    var statusText = PLAN_STEP_LABELS[step.status] || step.status;
                    if (step.status === 'awaiting_approval' && step.drafts_expired) statusText = 'Draft kedaluwarsa — tekan Lanjutkan';
                    titleWrap.appendChild(el('div', 'stoq-plan-step-status', statusText));
                }
                stepHead.appendChild(titleWrap);
                li.appendChild(stepHead);

                if (plan.status === 'proposed' && step.instruction && step.instruction !== step.title) {
                    li.appendChild(el('div', 'stoq-plan-step-instr', step.instruction));
                }

                if (step.result && step.status !== 'pending') {
                    var result = el('div', 'stoq-plan-step-result' + (step.status === 'error' ? ' is-err' : ''));
                    result.innerHTML = renderMarkdownSafe(step.result);
                    li.appendChild(result);
                }

                if (Array.isArray(step.outcomes) && step.outcomes.length > 0) {
                    var outs = el('div', 'stoq-plan-step-outcomes');
                    step.outcomes.forEach(function (o) {
                        var label = { confirmed: 'Disetujui', cancelled: 'Dibatalkan', error: 'Gagal', expired: 'Kedaluwarsa' }[o.outcome] || o.outcome;
                        outs.appendChild(el('div', 'stoq-plan-outcome is-' + o.outcome, label + ': ' + (o.title || 'draft')));
                    });
                    li.appendChild(outs);
                }

                var trace = buildStepsTrace(step.trace, false);
                if (trace) li.appendChild(trace);

                if (Array.isArray(step.pending_actions) && step.pending_actions.length > 0) {
                    var actWrap = el('div', 'stoq-plan-step-actions');
                    step.pending_actions.forEach(function (action) {
                        var existing = card._actionEls[action.token];
                        if (existing) {
                            actWrap.appendChild(existing);
                            return;
                        }
                        card._actionEls[action.token] = appendActionCard(action, {
                            container: actWrap,
                            onDone: function () { refreshPlan(card, true); }
                        });
                    });
                    li.appendChild(actWrap);
                }

                list.appendChild(li);
            });
            card.appendChild(list);

            var btns = el('div', 'stoq-plan-btns');
            card.appendChild(btns);
            card._btns = btns;
            refreshPlanButtons(card);
        }

        function refreshPlanButtons(card) {
            var plan = card._plan;
            var btns = card._btns;
            if (!btns) return;
            btns.innerHTML = '';

            function button(label, cls, handler) {
                var b = el('button', 'btn btn-sm ' + cls, label);
                b.type = 'button';
                b.disabled = !!card._running;
                b.addEventListener('click', handler);
                btns.appendChild(b);
                return b;
            }

            if (plan.status === 'proposed') {
                var active = plan.steps.filter(function (s) { return !card._skip[s.index]; }).length;
                var run = button(active > 0 ? 'Jalankan rencana (' + active + ' langkah)' : 'Pilih langkah dulu', 'btn-primary', function () { approvePlan(card); });
                if (active === 0) run.disabled = true;
                button('Batal', 'btn-outline', function () { cancelPlan(card); });
                btns.appendChild(el('div', 'stoq-plan-hint', 'Hapus centang pada langkah yang tidak perlu. Perubahan data tetap meminta persetujuan Anda.'));
            } else if (plan.status === 'running') {
                if (card._running) {
                    btns.appendChild(el('div', 'stoq-plan-hint is-live', 'Agen sedang mengerjakan langkah…'));
                } else {
                    button('Lanjutkan', 'btn-primary', function () { runPlan(card); });
                    button('Hentikan', 'btn-outline', function () { cancelPlan(card); });
                }
            } else if (plan.status === 'waiting') {
                var expired = plan.steps.some(function (s) { return s.status === 'awaiting_approval' && s.drafts_expired; });
                if (expired) {
                    button('Lanjutkan', 'btn-primary', function () { runPlan(card, { resume: true }); });
                } else {
                    btns.appendChild(el('div', 'stoq-plan-hint', 'Setujui atau batalkan draft di atas untuk melanjutkan rencana.'));
                }
                button('Hentikan rencana', 'btn-outline', function () { cancelPlan(card); });
            } else if (plan.status === 'failed') {
                button('Coba lagi langkah ini', 'btn-primary', function () { runPlan(card, { resume: true }); });
                button('Hentikan', 'btn-outline', function () { cancelPlan(card); });
            }
        }

        async function approvePlan(card) {
            var plan = card._plan;
            var skip = plan.steps.filter(function (s) { return card._skip[s.index]; }).map(function (s) { return s.index; });
            card._running = true;
            refreshPlanButtons(card);
            try {
                var r = await apiPost('/api/ai/plans/' + encodeURIComponent(plan.uuid) + '/approve', { skip: skip });
                card._running = false;
                if (r.data.plan) updatePlanCard(card, r.data.plan);
                if (!r.res.ok || !r.data.ok) {
                    notify(r.data.error || 'Gagal menyetujui rencana.', 'error');
                    return;
                }
                emitAiEvent({ type: 'plan:approved', plan: r.data.plan });
                runPlan(card);
            } catch (e) {
                card._running = false;
                refreshPlanButtons(card);
                notify('Koneksi ke server gagal.', 'error');
            }
        }

        async function cancelPlan(card) {
            var plan = card._plan;
            try {
                var r = await apiPost('/api/ai/plans/' + encodeURIComponent(plan.uuid) + '/cancel', {});
                if (r.data.plan) updatePlanCard(card, r.data.plan);
                if (!r.res.ok || !r.data.ok) notify(r.data.error || 'Gagal membatalkan rencana.', 'error');
                else emitAiEvent({ type: 'plan:cancelled', plan: r.data.plan });
            } catch (e) {
                notify('Koneksi ke server gagal.', 'error');
            }
        }

        async function refreshPlan(card, continueIfRunning) {
            try {
                var res = await fetch('/api/ai/plans/' + encodeURIComponent(card._plan.uuid), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                var data = await res.json().catch(function () { return {}; });
                if (data.csrf_hash && csrfInput) csrfInput.value = data.csrf_hash;
                if (!data.plan) return;
                updatePlanCard(card, data.plan);
                if (continueIfRunning && data.plan.status === 'running') runPlan(card);
            } catch (e) {
                // Abaikan: pengguna bisa menekan Lanjutkan.
            }
        }

        // Jalankan langkah demi langkah sampai rencana selesai, berhenti di draft, atau gagal.
        async function runPlan(card, opts) {
            opts = opts || {};
            if (card._running) return;
            card._running = true;
            var first = true;
            try {
                for (var guard = 0; guard < 12; guard++) {
                    var plan = card._plan;
                    var canResume = first && opts.resume && (plan.status === 'failed' || plan.status === 'waiting');
                    if (plan.status !== 'running' && !canResume) break;
                    first = false;

                    var next = plan.steps.find(function (s) { return s.status === 'pending'; });
                    if (next && plan.status === 'running') {
                        next.status = 'running';
                        emitAiEvent({ type: 'plan:step-start', plan_uuid: plan.uuid, index: next.index, title: next.title, total: plan.steps.length, plan: plan });
                    }
                    updatePlanCard(card, plan);

                    var r = await apiPost('/api/ai/plans/' + encodeURIComponent(plan.uuid) + '/step', {});
                    if (r.data.plan) updatePlanCard(card, r.data.plan);
                    if (!r.res.ok || !r.data.ok) {
                        notify(r.data.error || 'Langkah rencana gagal dijalankan.', 'error');
                        break;
                    }
                    if (r.data.ran_index !== null && r.data.ran_index !== undefined) {
                        emitAiEvent({
                            type: 'plan:step-done',
                            plan_uuid: plan.uuid,
                            index: r.data.ran_index,
                            steps: Array.isArray(r.data.steps) ? r.data.steps : [],
                            pending_actions: Array.isArray(r.data.pending_actions) ? r.data.pending_actions : [],
                            status: r.data.plan ? r.data.plan.status : '',
                            plan: r.data.plan || null
                        });
                    }
                    var nowPlan = card._plan;
                    if (nowPlan.status === 'done') {
                        notify('Rencana selesai: ' + nowPlan.goal, 'success');
                        emitAiEvent({ type: 'plan:done', plan: nowPlan });
                        break;
                    }
                    if (nowPlan.status === 'waiting') {
                        notify('Ada draft yang menunggu persetujuan Anda.', 'warning');
                        break;
                    }
                    if (nowPlan.status !== 'running') break;
                }
            } catch (e) {
                notify('Koneksi ke server gagal saat menjalankan rencana.', 'error');
            } finally {
                card._running = false;
                updatePlanCard(card, card._plan);
            }
        }

        // Jejak agen: tampilkan setiap tool yang dipanggil agen beserta hasilnya.
        var TRACE_ICONS = { ok: '✓', confirmed: '✓', draft: '⏸', cancelled: '–', expired: '⌛', error: '✕' };

        function traceSummaryText(wrap) {
            var total = wrap.querySelectorAll('.stoq-ai-trace-step').length;
            var drafts = wrap.querySelectorAll('.stoq-ai-trace-step.is-draft').length;
            return 'Langkah agen: ' + total + ' aksi' +
                (drafts > 0 ? ' · ' + drafts + ' draft menunggu persetujuan' : '');
        }

        function setTraceStepStatus(li, status, note) {
            li.className = 'stoq-ai-trace-step is-' + status;
            var icon = li.querySelector('.stoq-ai-trace-icon');
            if (icon) icon.textContent = TRACE_ICONS[status] || '✓';

            var noteEl = li.querySelector('.stoq-ai-trace-note');
            if (note) {
                if (!noteEl) {
                    noteEl = document.createElement('div');
                    noteEl.className = 'stoq-ai-trace-note';
                    li.appendChild(noteEl);
                }
                noteEl.textContent = note;
            } else if (noteEl) {
                noteEl.remove();
            }
        }

        // Dipanggil setelah kartu persetujuan dikonfirmasi/dibatalkan.
        function updateTraceStep(token, status, note) {
            if (!token || !status) return;
            messagesEl.querySelectorAll('.stoq-ai-trace-step[data-action-token]').forEach(function (li) {
                if (li.getAttribute('data-action-token') !== token) return;
                setTraceStepStatus(li, status, note);
                li.removeAttribute('data-action-token');
                var wrap = li.closest('.stoq-ai-trace');
                var summary = wrap && wrap.querySelector('summary');
                if (summary) summary.textContent = traceSummaryText(wrap);
            });
        }

        function buildStepsTrace(steps, openByDefault) {
            if (!Array.isArray(steps) || steps.length === 0) return null;

            var wrap = document.createElement('details');
            wrap.className = 'stoq-ai-trace';
            if (openByDefault) wrap.open = true;

            var summary = document.createElement('summary');
            wrap.appendChild(summary);

            var list = document.createElement('ol');
            list.className = 'stoq-ai-trace-list';
            steps.forEach(function (step) {
                var li = document.createElement('li');
                if (step.action_token) li.setAttribute('data-action-token', step.action_token);

                var head = document.createElement('div');
                head.className = 'stoq-ai-trace-head';

                var icon = document.createElement('span');
                icon.className = 'stoq-ai-trace-icon';
                icon.setAttribute('aria-hidden', 'true');
                head.appendChild(icon);

                var label = document.createElement('span');
                label.className = 'stoq-ai-trace-label';
                label.textContent = step.label || step.tool || '';
                head.appendChild(label);

                var tool = document.createElement('code');
                tool.textContent = step.tool || '';
                head.appendChild(tool);
                li.appendChild(head);

                if (Array.isArray(step.args) && step.args.length > 0) {
                    var args = document.createElement('div');
                    args.className = 'stoq-ai-trace-args';
                    args.textContent = step.args.join(' · ');
                    li.appendChild(args);
                }
                setTraceStepStatus(li, step.status || 'ok', step.note || '');
                list.appendChild(li);
            });
            wrap.appendChild(list);
            summary.textContent = traceSummaryText(wrap);

            return wrap;
        }

        function appendMsg(text, kind) {
            var div = document.createElement('div');
            div.className = 'stoq-ai-msg stoq-ai-msg--' + kind;
            if (kind === 'bot') {
                div.innerHTML = renderMarkdownSafe(text);
            } else {
                div.textContent = text;
            }
            messagesEl.appendChild(div);
            messagesEl.scrollTop = messagesEl.scrollHeight;
            return div;
        }

        if (openBtn) {
            openBtn.addEventListener('click', function () {
                if (backdrop) {
                    openDrawer();
                } else {
                    var wsChat = document.getElementById('stoqAiWorkspaceChat');
                    if (wsChat && wsChat.scrollIntoView) wsChat.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    input.focus();
                }
            });
        }
        if (closeBtn && backdrop) closeBtn.addEventListener('click', closeDrawer);
        if (newSessionBtn) newSessionBtn.addEventListener('click', createNewSession);
        if (historyToggleBtn && historyPanel) {
            historyToggleBtn.addEventListener('click', function () {
                var nextHidden = !historyPanel.hidden;
                historyPanel.hidden = nextHidden;
                historyToggleBtn.setAttribute('aria-expanded', nextHidden ? 'false' : 'true');
                if (!nextHidden) loadSessionsList();
            });
        }
        if (backdrop) {
            backdrop.addEventListener('click', function (e) {
                if (e.target === backdrop) closeDrawer();
            });
        } else {
            ensureChatInitialized();
        }

        // Pintu masuk kontekstual: tombol "Tanya Agen" di halaman mana pun membuka chat
        // dan langsung mengirim pertanyaan yang sesuai dengan halaman tersebut.
        async function askAgent(prompt) {
            prompt = String(prompt || '').trim();
            if (!prompt) return;
            if (backdrop) {
                openDrawer();
            } else {
                var wsChat = document.getElementById('stoqAiWorkspaceChat');
                if (wsChat && wsChat.scrollIntoView) wsChat.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
            await ensureChatInitialized();
            input.value = prompt;
            autoGrowInput();
            if (busy) {
                input.focus();
                notify('Agen masih menjawab pertanyaan sebelumnya. Pertanyaan sudah diisi, kirim setelah selesai.', 'warning');
                return;
            }
            form.dispatchEvent(new Event('submit', { cancelable: true }));
        }
        window.stoqAgent = { ask: askAgent };

        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-ask-agent]');
            if (!trigger) return;
            e.preventDefault();
            e.stopPropagation();
            askAgent(trigger.getAttribute('data-ask-agent'));
        });

        document.querySelectorAll('.stoq-ai-chip').forEach(function (chip) {
            chip.addEventListener('click', function () {
                var prompt = chip.getAttribute('data-ai-prompt') || '';
                if (!prompt || busy) return;
                input.value = prompt;
                form.dispatchEvent(new Event('submit', { cancelable: true }));
            });
        });

        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (busy) return;

            var text = (input.value || '').trim();
            if (!text) return;

            busy = true;
            input.value = '';
            autoGrowInput();
            if (sendBtn) sendBtn.setAttribute('disabled', 'disabled');

            appendMsg(text, 'user');
            var loadingEl = appendMsg('Agen sedang merencanakan dan memeriksa data...', 'bot');
            emitAiEvent({ type: 'chat:thinking', message: text });

            try {
                var headers = {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                };
                if (csrfInput && csrfInput.value) {
                    headers['X-CSRF-TOKEN'] = csrfInput.value;
                }

                var res = await fetch(form.getAttribute('action') || '/api/ai/chat', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        message: text,
                        session_uuid: currentSessionUuid
                    })
                });

                var data = await res.json().catch(function () { return {}; });
                if (data.csrf_hash && csrfInput) {
                    csrfInput.value = data.csrf_hash;
                }
                if (data.session && data.session.uuid) {
                    setCurrentSession(data.session.uuid);
                    loadSessionsList();
                }

                var trace = buildStepsTrace(data.steps, true);
                if (trace) messagesEl.insertBefore(trace, loadingEl);

                if (res.ok && data.ok && data.reply) {
                    loadingEl.innerHTML = renderMarkdownSafe(data.reply);
                    if (Array.isArray(data.pending_actions)) {
                        data.pending_actions.forEach(function (a) { appendActionCard(a); });
                    }
                    if (data.plan) {
                        renderPlanCard(data.plan);
                        emitAiEvent({ type: 'plan:proposed', plan: data.plan });
                    }
                    emitAiEvent({
                        type: 'chat:reply',
                        ok: true,
                        steps: Array.isArray(data.steps) ? data.steps : [],
                        pending_actions: Array.isArray(data.pending_actions) ? data.pending_actions : []
                    });
                } else {
                    loadingEl.className = 'stoq-ai-msg stoq-ai-msg--error';
                    loadingEl.textContent = data.error || 'Gagal mendapatkan jawaban dari Asisten AI.';
                    emitAiEvent({ type: 'chat:reply', ok: false, steps: [] });
                }
            } catch (err) {
                loadingEl.className = 'stoq-ai-msg stoq-ai-msg--error';
                loadingEl.textContent = 'Koneksi ke server gagal. Silakan coba lagi.';
            } finally {
                busy = false;
                if (sendBtn) sendBtn.removeAttribute('disabled');
                input.focus();
            }
        });
    })();
})();

(function () {
    // ===== Markas Agen AI: Tab Terpadu & Kantor Virtual Bergerak =====
    var office = document.getElementById('stoqAgentOffice');
    var tabsNav = document.getElementById('stoqAgentTabs');
    var sheet = document.getElementById('stoqAgentSheet');
    var sheetBackdrop = document.getElementById('stoqAgentSheetBackdrop');
    var sheetTitle = document.getElementById('stoqAgentSheetTitle');
    var sheetBody = document.getElementById('stoqAgentSheetBody');
    var sheetClose = document.getElementById('stoqAgentSheetClose');
    var tabLabels = { inbox: 'Persetujuan', activity: 'Aktivitas', settings: 'Setting' };

    function setActiveTab(target, openSheet) {
        tabsNav.querySelectorAll('[data-agent-tab]').forEach(function (a) {
            var active = openSheet && a.getAttribute('data-agent-tab') === target;
            a.classList.toggle('btn-primary', active);
            a.classList.toggle('btn-outline', !active);
            if (active) a.setAttribute('aria-current', 'page');
            else a.removeAttribute('aria-current');
        });
        document.querySelectorAll('.stoq-agent-tab-panel').forEach(function (p) {
            p.hidden = p.getAttribute('data-agent-panel') !== target;
        });
        if (sheet && openSheet) {
            if (sheetTitle) sheetTitle.textContent = tabLabels[target] || 'Agen AI';
            sheet.classList.add('is-open');
            sheet.setAttribute('data-sheet-open', 'true');
            if (sheetBackdrop) sheetBackdrop.hidden = false;
            if (sheetBody) sheetBody.scrollTop = 0;
        }
    }

    function closeAgentSheet() {
        if (!sheet) return;
        sheet.classList.remove('is-open');
        sheet.setAttribute('data-sheet-open', 'false');
        if (sheetBackdrop) sheetBackdrop.hidden = true;
        if (tabsNav) {
            tabsNav.querySelectorAll('[data-agent-tab]').forEach(function (a) {
                a.classList.remove('btn-primary');
                a.classList.add('btn-outline');
                a.removeAttribute('aria-current');
            });
        }
    }

    if (tabsNav) {
        // Saat baru masuk halaman Agen AI: tutup sheet agar 3D tampil penuh,
        // kecuali dibuka langsung ke /agent/activity, /agent/settings, atau hash #gemini.
        var initialPath = window.location.pathname || '';
        var initialHash = window.location.hash || '';
        if (initialHash === '#gemini' || initialPath.indexOf('/agent/settings') === 0) {
            setActiveTab('settings', true);
            if (initialHash === '#gemini') {
                setTimeout(function () {
                    var el = document.getElementById('gemini');
                    if (el && el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 120);
            }
        } else if (initialPath.indexOf('/agent/activity') === 0) {
            setActiveTab('activity', true);
        } else if (sheet) {
            closeAgentSheet();
        }

        tabsNav.addEventListener('click', function (e) {
            var link = e.target.closest ? e.target.closest('[data-agent-tab]') : null;
            if (!link) return;
            var target = link.getAttribute('data-agent-tab');
            var panel = document.querySelector('.stoq-agent-tab-panel[data-agent-panel="' + target + '"]');
            if (!panel) return;

            e.preventDefault();
            var alreadyOpen = sheet && sheet.classList.contains('is-open') && !panel.hidden;
            if (alreadyOpen) {
                closeAgentSheet();
                return;
            }
            setActiveTab(target, true);
            var href = link.getAttribute('href');
            if (href && window.history && window.history.replaceState) {
                window.history.replaceState(null, '', href);
            }
        });
    }

    if (sheetClose) sheetClose.addEventListener('click', closeAgentSheet);
    if (sheetBackdrop) sheetBackdrop.addEventListener('click', closeAgentSheet);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sheet && sheet.classList.contains('is-open')) {
            closeAgentSheet();
        }
    });

    // Baris tabel yang bisa diklik penuh (mis. daftar Pesanan Pembelian).
    document.addEventListener('click', function (e) {
        var row = e.target.closest ? e.target.closest('tr[data-row-href]') : null;
        if (!row) return;
        if (e.target.closest('a, button, input, select, textarea, label, form')) return;
        var href = row.getAttribute('data-row-href');
        if (href) window.location.href = href;
    });

})();

// ===== WhatsApp agen: tautkan lewat QR (perangkat tertaut) =====
(function initWhatsAppConnect() {
    var box = document.querySelector('[data-wa-connect]');
    if (!box) return;
    var pill = box.querySelector('[data-wa-pill]');
    var qrWrap = box.querySelector('[data-wa-qr]');
    var qrImg = box.querySelector('[data-wa-qr-img]');
    var info = box.querySelector('[data-wa-info]');
    var connectBtn = box.querySelector('[data-wa-connect-btn]');
    var logoutBtn = box.querySelector('[data-wa-logout-btn]');
    var timer = null;
    var lastState = '';

    function csrf() {
        var el = document.querySelector('input[name="csrf_test_name"]');
        return el ? el.value : '';
    }

    function setCsrf(hash) {
        if (!hash) return;
        document.querySelectorAll('input[name="csrf_test_name"]').forEach(function (el) { el.value = hash; });
    }

    var LABELS = {
        connected: 'Tersambung',
        qr: 'Menunggu dipindai',
        connecting: 'Menyambungkan…',
        reconnecting: 'Menyambung ulang…',
        disconnected: 'Belum tersambung',
        unavailable: 'Gateway tidak aktif'
    };

    function render(s) {
        var state = s.state || 'disconnected';
        box.setAttribute('data-state', state);
        pill.textContent = LABELS[state] || state;
        pill.className = 'stoq-wa-pill is-' + state;
        qrWrap.hidden = state !== 'qr' || !s.qr;
        if (s.qr && state === 'qr') qrImg.src = s.qr;
        connectBtn.hidden = !(state === 'disconnected');
        logoutBtn.hidden = !(state === 'connected' || state === 'qr' || state === 'connecting' || state === 'reconnecting');
        logoutBtn.textContent = state === 'connected' ? 'Putuskan' : 'Batalkan';

        var text = '';
        if (state === 'connected') {
            text = 'Agen memakai nomor ' + (s.phone_label || s.phone || '') + (s.name ? ' (' + s.name + ')' : '') + '. Balasan dari nomor supplier terdaftar akan muncul di halaman pesanan dan supplier; chat lain tidak disimpan.';
        } else if (state === 'unavailable') {
            text = (s.error || 'Gateway WhatsApp belum berjalan.') + ' Jalankan layanan wa-gateway (docker compose up -d wa-gateway). Sementara itu pesan tetap bisa dikirim lewat tautan WhatsApp.';
        } else if (state === 'disconnected') {
            text = s.error || 'Tekan Hubungkan WhatsApp, lalu pindai QR dari HP.';
        } else if (state !== 'qr') {
            text = 'Menyiapkan sambungan ke WhatsApp…';
        }
        info.textContent = text;
        info.hidden = text === '';

        if (state === 'connected' && lastState && lastState !== 'connected' && window.stoqToast) {
            window.stoqToast.show('WhatsApp agen tersambung.', 'success', 5000);
        }
        lastState = state;

        clearTimeout(timer);
        if (['qr', 'connecting', 'reconnecting'].indexOf(state) !== -1) timer = setTimeout(refresh, 3000);
        else if (state === 'connected') timer = setTimeout(refresh, 30000);
    }

    async function refresh() {
        try {
            var res = await fetch('/agent/whatsapp/status', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            var data = await res.json();
            setCsrf(data.csrf_hash);
            render(data);
        } catch (e) {
            render({ state: 'unavailable', error: 'Status WhatsApp tidak dapat dimuat.' });
        }
    }

    async function post(url) {
        connectBtn.disabled = true;
        logoutBtn.disabled = true;
        try {
            var res = await fetch(url, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() } });
            var data = await res.json().catch(function () { return {}; });
            setCsrf(data.csrf_hash);
            render(data);
        } catch (e) {
            if (window.stoqToast) window.stoqToast.show('Gagal menghubungi server.', 'error', 5000);
        } finally {
            connectBtn.disabled = false;
            logoutBtn.disabled = false;
        }
    }

    connectBtn.addEventListener('click', function () { pill.textContent = 'Menyiapkan QR…'; post('/agent/whatsapp/connect'); });
    logoutBtn.addEventListener('click', function () {
        if (lastState === 'connected' && !window.confirm('Putuskan WhatsApp dari agen? Agen tidak bisa lagi mengirim atau membaca pesan supplier.')) return;
        post('/agent/whatsapp/logout');
    });
    refresh();
})();

/* Dropdown custom se-tema: select asli tetap di DOM (form, name, value),
   tombol + menu ini yang dilihat dan dioperasikan pengguna. */
(function () {
    var openWrap = null;

    function close(wrap) {
        if (!wrap) return;
        wrap.classList.remove('is-open', 'is-up');
        var btn = wrap.querySelector('.stoq-select-btn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
        if (openWrap === wrap) openWrap = null;
    }

    function enhance(select) {
        if (select.dataset.stoqSelect || select.multiple || select.size > 1) return;
        select.dataset.stoqSelect = '1';

        var wrap = document.createElement('div');
        wrap.className = 'stoq-select';
        if (select.getAttribute('style')) {
            wrap.setAttribute('style', select.getAttribute('style'));
            select.removeAttribute('style');
        }
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);
        select.classList.add('stoq-select-native');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        var wasRequired = select.required;
        if (wasRequired) select.removeAttribute('required');

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'stoq-select-btn';
        btn.setAttribute('aria-haspopup', 'listbox');
        btn.setAttribute('aria-expanded', 'false');
        var label = select.id ? document.querySelector('label[for="' + select.id + '"]') : null;
        var name = select.getAttribute('aria-label') || select.title || (label ? label.textContent.trim() : '');
        if (name) btn.setAttribute('aria-label', name);
        var valueSpan = document.createElement('span');
        valueSpan.className = 'stoq-select-value';
        btn.appendChild(valueSpan);
        wrap.appendChild(btn);
        if (label) {
            label.addEventListener('click', function (e) { e.preventDefault(); btn.focus(); });
        }

        var menu = document.createElement('div');
        menu.className = 'stoq-select-menu';
        menu.setAttribute('role', 'listbox');
        if (name) menu.setAttribute('aria-label', name);
        wrap.appendChild(menu);

        var activeIndex = -1;
        var typeBuffer = '';
        var typeTimer = null;

        function options() { return Array.prototype.slice.call(select.options); }

        function sync() {
            var opt = select.options[select.selectedIndex];
            valueSpan.textContent = opt ? opt.textContent.trim() : '';
            btn.classList.toggle('is-placeholder', !opt || opt.value === '');
            btn.disabled = select.disabled;
            Array.prototype.forEach.call(menu.children, function (el, i) {
                el.classList.toggle('is-selected', i === select.selectedIndex);
                el.setAttribute('aria-selected', i === select.selectedIndex ? 'true' : 'false');
            });
        }

        function build() {
            menu.innerHTML = '';
            options().forEach(function (opt, i) {
                var el = document.createElement('div');
                el.className = 'stoq-select-option' + (opt.disabled ? ' is-disabled' : '');
                el.setAttribute('role', 'option');
                el.textContent = opt.textContent.trim();
                el.addEventListener('mouseenter', function () { setActive(i); });
                el.addEventListener('click', function () {
                    if (opt.disabled) return;
                    choose(i);
                    btn.focus();
                });
                menu.appendChild(el);
            });
            sync();
        }

        function setActive(i) {
            var opts = options();
            if (i < 0 || i >= opts.length) return;
            activeIndex = i;
            Array.prototype.forEach.call(menu.children, function (el, j) {
                el.classList.toggle('is-active', j === i);
            });
            if (menu.children[i]) menu.children[i].scrollIntoView({ block: 'nearest' });
        }

        function move(delta) {
            var opts = options();
            var i = activeIndex;
            for (var step = 0; step < opts.length; step++) {
                i = (i + delta + opts.length) % opts.length;
                if (!opts[i].disabled) break;
            }
            setActive(i);
        }

        function choose(i) {
            if (select.selectedIndex !== i) {
                select.selectedIndex = i;
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            sync();
            close(wrap);
        }

        function open() {
            if (select.disabled) return;
            if (openWrap && openWrap !== wrap) close(openWrap);
            build();
            wrap.classList.add('is-open');
            btn.setAttribute('aria-expanded', 'true');
            openWrap = wrap;
            var rect = wrap.getBoundingClientRect();
            var menuHeight = Math.min(menu.scrollHeight, 264);
            wrap.classList.toggle('is-up', rect.bottom + menuHeight + 12 > window.innerHeight && rect.top > menuHeight);
            setActive(select.selectedIndex >= 0 ? select.selectedIndex : 0);
        }

        btn.addEventListener('click', function () {
            if (wrap.classList.contains('is-open')) close(wrap); else open();
        });

        btn.addEventListener('keydown', function (e) {
            var isOpen = wrap.classList.contains('is-open');
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!isOpen) open(); else move(e.key === 'ArrowDown' ? 1 : -1);
            } else if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (isOpen && activeIndex >= 0) choose(activeIndex); else open();
            } else if (e.key === 'Escape' && isOpen) {
                e.preventDefault();
                close(wrap);
            } else if (e.key === 'Home' && isOpen) {
                e.preventDefault(); setActive(0);
            } else if (e.key === 'End' && isOpen) {
                e.preventDefault(); setActive(options().length - 1);
            } else if (e.key === 'Tab') {
                close(wrap);
            } else if (e.key.length === 1 && !e.metaKey && !e.ctrlKey && !e.altKey) {
                typeBuffer += e.key.toLowerCase();
                clearTimeout(typeTimer);
                typeTimer = setTimeout(function () { typeBuffer = ''; }, 600);
                var opts = options();
                for (var i = 0; i < opts.length; i++) {
                    if (!opts[i].disabled && opts[i].textContent.trim().toLowerCase().indexOf(typeBuffer) === 0) {
                        if (!isOpen) open();
                        setActive(i);
                        break;
                    }
                }
            }
        });

        select.addEventListener('change', sync);
        new MutationObserver(build).observe(select, { childList: true, attributes: true, attributeFilter: ['disabled'] });

        if (wasRequired && select.form) {
            select.form.addEventListener('submit', function (e) {
                if (select.value === '') {
                    e.preventDefault();
                    btn.focus();
                    open();
                }
            });
        }

        build();
    }

    document.querySelectorAll('select').forEach(enhance);
    document.addEventListener('click', function (e) {
        if (openWrap && !openWrap.contains(e.target)) close(openWrap);
    });
})();

