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
            installBtn.setAttribute('aria-label', 'Stokpedia sudah terpasang di perangkat ini');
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
            installBtn.setAttribute('aria-label', 'Pasang Stokpedia sekarang');
            if (label) label.textContent = 'Pasang Aplikasi';
        });

        window.addEventListener('appinstalled', function () {
            deferredPrompt = null;
            markInstalled();
            notify('Stokpedia berhasil dipasang di perangkat ini.', 'success');
        });

        installBtn.addEventListener('click', function () {
            if (installBtn.classList.contains('is-installed')) return;

            var prompt = deferredPrompt;
            if (!prompt) {
                var isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);
                notify(
                    isIos
                        ? 'Di iPhone/iPad: buka tombol Bagikan, lalu pilih "Tambahkan ke Layar Utama".'
                        : 'Browser ini belum menawarkan instalasi otomatis. Buka menu browser lalu pilih "Install aplikasi" / "Pasang Stokpedia".',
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
                    notify('Stokpedia berhasil dipasang di perangkat ini.', 'success');
                } else {
                    notify('Instalasi dibatalkan. Tombol ini bisa dicoba lagi nanti.', 'warning');
                }
            }).catch(function () {
                notify('Instalasi tidak dapat dilanjutkan. Coba lagi dari menu browser.', 'warning');
            });
        });
    })();
})();
