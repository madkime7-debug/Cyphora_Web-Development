/**
 * JodohTani - High-Performance Master Application Script
 * Optimized for Mobile & Tablet Smooth Performance (60 FPS)
 */

(function() {
    'use strict';

    document.addEventListener("DOMContentLoaded", function() {
        
        // 1. Auto dismiss bootstrap alerts safely
        const alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
        if (alerts.length > 0) {
            setTimeout(function() {
                alerts.forEach(function(alert) {
                    try {
                        if (window.bootstrap && bootstrap.Alert) {
                            let bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                            bsAlert.close();
                        } else {
                            alert.style.display = 'none';
                        }
                    } catch (e) {}
                });
            }, 5000);
        }

        // 2. UNIFIED SINGLE MASTER COUNTDOWN TIMER
        initMasterAuctionCountdown();

        // 3. Live Image Preview for File Inputs
        const fileInputs = document.querySelectorAll('input[type="file"][data-preview]');
        fileInputs.forEach(function(input) {
            input.addEventListener('change', function() {
                const previewId = input.getAttribute('data-preview');
                const previewImg = document.getElementById(previewId);
                if (!previewImg) return;

                if (input.files && input.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        previewImg.src = e.target.result;
                        previewImg.style.display = 'block';
                    };
                    reader.readAsDataURL(input.files[0]);
                }
            });
        });

        // 4. Dynamic Indonesian Location Dropdown Handler
        const provSelect = document.getElementById('select_provinsi');
        const kotaSelect = document.getElementById('select_kota');

        if (provSelect && kotaSelect && window.indonesiaLocations) {
            provSelect.addEventListener('change', function() {
                const selectedProv = this.value;
                kotaSelect.innerHTML = '<option value="">-- Pilih Kota / Kabupaten --</option>';
                
                if (selectedProv && window.indonesiaLocations[selectedProv]) {
                    const fragment = document.createDocumentFragment();
                    window.indonesiaLocations[selectedProv].forEach(function(city) {
                        const opt = document.createElement('option');
                        opt.value = city;
                        opt.textContent = city;
                        fragment.appendChild(opt);
                    });
                    kotaSelect.appendChild(fragment);
                    kotaSelect.disabled = false;
                } else {
                    kotaSelect.disabled = true;
                }
            });
        }
    });

    /**
     * High-Performance Single Master Timer Loop
     * Avoids CPU thrashing and battery drain by using a single batched tick.
     */
    function initMasterAuctionCountdown() {
        const countdownNodes = document.querySelectorAll('.auction-countdown, [data-countdown]');
        const bigCountHours = document.getElementById('countHours');
        const bigCountMins = document.getElementById('countMins');
        const bigCountSecs = document.getElementById('countSecs');
        const bigCountdownTarget = document.getElementById('bigAuctionCountdownTarget');

        // Cache elements and parsed timestamps
        const timerItems = [];

        countdownNodes.forEach(function(el) {
            const rawTime = el.getAttribute('data-endtime') || el.getAttribute('data-end');
            if (!rawTime) return;
            let parsedTarget;
            if (!isNaN(rawTime) && rawTime.trim() !== '') {
                parsedTarget = parseInt(rawTime) * 1000;
            } else {
                parsedTarget = new Date(rawTime).getTime();
            }
            if (isNaN(parsedTarget)) return;

            const auctionId = el.getAttribute('data-id');
            const formatShort = el.classList.contains('countdown-short');

            timerItems.push({
                el: el,
                target: parsedTarget,
                id: auctionId,
                formatShort: formatShort,
                ended: false
            });
        });

        let bigTargetTime = null;
        if (bigCountHours && bigCountMins && bigCountSecs) {
            const rawBig = bigCountdownTarget ? (bigCountdownTarget.getAttribute('data-endtime') || bigCountdownTarget.getAttribute('data-end')) : null;
            if (rawBig) {
                // If it's a numeric unix timestamp (from strtotime), use it directly (multiply by 1000 for JS)
                if (!isNaN(rawBig) && rawBig.trim() !== '') {
                    bigTargetTime = parseInt(rawBig) * 1000;
                } else {
                    bigTargetTime = new Date(rawBig).getTime();
                }
            } else if (window.auctionEndTime) {
                bigTargetTime = new Date(window.auctionEndTime).getTime();
            }
        }

        if (timerItems.length === 0 && !bigTargetTime) return;

        function tick() {
            // Apply server clock offset to prevent desync (Client time ahead/behind)
            const now = Date.now() + (window.serverClockOffset || 0);

            // Update card countdown items in a single pass
            for (let i = 0; i < timerItems.length; i++) {
                const item = timerItems[i];
                if (item.ended) continue;

                const distance = item.target - now;

                if (distance <= 0) {
                    item.ended = true;
                    item.el.textContent = "Selesai";
                    item.el.classList.remove('text-danger', 'bg-danger', 'bg-opacity-10');
                    item.el.classList.add('text-muted');

                    if (item.id) {
                        const bidForm = document.getElementById('bidForm-' + item.id);
                        if (bidForm) {
                            bidForm.innerHTML = '<div class="alert alert-secondary py-2 small mb-0"><i class="fas fa-lock me-1"></i> Waktu lelang telah berakhir.</div>';
                        }
                    }
                    continue;
                }

                const days = Math.floor(distance / 86400000);
                const hours = Math.floor((distance % 86400000) / 3600000);
                const minutes = Math.floor((distance % 3600000) / 60000);
                const seconds = Math.floor((distance % 60000) / 1000);

                const hStr = hours < 10 ? '0' + hours : hours;
                const mStr = minutes < 10 ? '0' + minutes : minutes;
                const sStr = seconds < 10 ? '0' + seconds : seconds;

                if (item.formatShort) {
                    item.el.textContent = days > 0 ? `${days}h ${hStr}j` : `${hStr}:${mStr}:${sStr}`;
                } else {
                    item.el.textContent = days > 0 ? `${days}h ${hStr}j ${mStr}m ${sStr}d` : `${hStr}j ${mStr}m ${sStr}d`;
                }
            }

            // Update big detail countdown digits if present
            if (bigTargetTime && bigCountHours && bigCountMins && bigCountSecs) {
                const bigDistance = bigTargetTime - now;
                if (bigDistance <= 0) {
                    bigCountHours.textContent = "00";
                    bigCountMins.textContent = "00";
                    bigCountSecs.textContent = "00";
                } else {
                    const bHours = Math.floor(bigDistance / 3600000);
                    const bMins = Math.floor((bigDistance % 3600000) / 60000);
                    const bSecs = Math.floor((bigDistance % 60000) / 1000);

                    bigCountHours.textContent = bHours < 10 ? '0' + bHours : bHours;
                    bigCountMins.textContent = bMins < 10 ? '0' + bMins : bMins;
                    bigCountSecs.textContent = bSecs < 10 ? '0' + bSecs : bSecs;
                }
            }
        }

        // Run immediately
        tick();

        // Master interval with Page Visibility optimization
        let timerInterval = setInterval(tick, 1000);

        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                clearInterval(timerInterval);
                timerInterval = null;
            } else {
                tick();
                if (!timerInterval) {
                    timerInterval = setInterval(tick, 1000);
                }
            }
        });
    }

        // 5. Global Scroll-Triggered Reveal Animation Engine
        initScrollRevealEngine();

        // 6. Interactive Button Ripple Effect
        initButtonRippleEffect();

        // 7. Sticky Topbar Elevation on Scroll
        initScrollElevation();
    });

    /**
     * Scroll-Triggered Reveal Animation Engine
     * High-performance IntersectionObserver with GPU compositing
     */
    function initScrollRevealEngine() {
        if (!('IntersectionObserver' in window)) {
            // Fallback for browsers without IntersectionObserver
            document.querySelectorAll('.reveal-on-scroll, [data-animate]').forEach(function(el) {
                el.classList.add('is-revealed');
            });
            return;
        }

        // Auto-assign animation targets across modern cards, stats, and grids
        const autoTargets = document.querySelectorAll(
            '.urgent-auction-card, .auction-card-figma, .product-card, ' +
            '.hero-match-card-figma, .stat-card-figma, .card-figma, ' +
            '.spec-grid-box, .preference-banner-box, .timeline-step, ' +
            '.auth-figma-container'
        );

        autoTargets.forEach(function(el, index) {
            if (!el.classList.contains('reveal-on-scroll') && !el.hasAttribute('data-animate')) {
                el.classList.add('reveal-on-scroll');
                
                // Calculate automatic stagger delay for siblings in a grid/row
                const parent = el.parentElement;
                if (parent) {
                    const siblings = Array.from(parent.children).filter(function(child) {
                        return child.matches && (child.matches('.col, .col-md-3, .col-md-4, .col-md-6, .col-lg-3, .col-lg-4, .col-lg-6') || child === el);
                    });
                    const siblingIdx = siblings.indexOf(el.closest('.col, .col-md-3, .col-md-4, .col-md-6, .col-lg-3, .col-lg-4, .col-lg-6') || el);
                    if (siblingIdx >= 0) {
                        el.style.transitionDelay = ((siblingIdx % 4) * 0.08) + 's';
                    }
                }
            }
        });

        const revealNodes = document.querySelectorAll('.reveal-on-scroll, [data-animate], .reveal-fade-up, .reveal-slide-left, .reveal-slide-right, .reveal-scale');
        if (revealNodes.length === 0) return;

        const observer = new IntersectionObserver(function(entries, obs) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    const target = entry.target;
                    target.classList.add('is-revealed', 'animated');
                    
                    // Trigger number counters if present inside revealed element
                    const counters = target.querySelectorAll('[data-counter], .stat-counter, .countdown-digits-huge, .metric-value-huge');
                    counters.forEach(function(c) {
                        animateNumberCounter(c);
                    });

                    obs.unobserve(target);
                }
            });
        }, {
            threshold: 0.08,
            rootMargin: '0px 0px -30px 0px'
        });

        revealNodes.forEach(function(node) {
            observer.observe(node);
        });
    }

    /**
     * Smooth Number Counter Animation for Dashboard Stats & Metrics
     */
    function animateNumberCounter(el) {
        if (el.getAttribute('data-counter-animated')) return;
        const text = el.textContent.trim();
        const match = text.match(/^([\D]*)(\d+[\d\.,]*)(.*)$/);
        if (!match) return;

        const prefix = match[1];
        const rawNumberStr = match[2].replace(/\./g, '').replace(/,/g, '');
        const targetValue = parseInt(rawNumberStr, 10);
        const suffix = match[3];

        if (isNaN(targetValue) || targetValue === 0) return;

        el.setAttribute('data-counter-animated', 'true');
        const duration = 750; // ms
        const startTime = performance.now();

        function updateCounter(currentTime) {
            const elapsed = currentTime - startTime;
            const progress = Math.min(elapsed / duration, 1);
            // Ease-out cubic calculation
            const easeProgress = 1 - Math.pow(1 - progress, 3);
            const currentValue = Math.floor(easeProgress * targetValue);

            // Format with Indonesian thousand separators if original was formatted
            let formattedValue = currentValue.toString();
            if (match[2].includes('.')) {
                formattedValue = currentValue.toLocaleString('id-ID');
            }

            el.textContent = prefix + formattedValue + suffix;

            if (progress < 1) {
                requestAnimationFrame(updateCounter);
            } else {
                el.textContent = text; // Ensure exact final text
            }
        }

        requestAnimationFrame(updateCounter);
    }

    /**
     * Tactile Material-style Button Ripple Effect
     */
    function initButtonRippleEffect() {
        document.addEventListener('click', function(e) {
            const btn = e.target.closest('.btn, .btn-forest, .btn-primary-custom, .btn-secondary-custom, .btn-sidebar-cta, .role-tab-btn');
            if (!btn) return;

            const rect = btn.getBoundingClientRect();
            const ripple = document.createElement('span');
            ripple.className = 'btn-ripple-wave';

            const size = Math.max(rect.width, rect.height);
            const x = e.clientX - rect.left - size / 2;
            const y = e.clientY - rect.top - size / 2;

            ripple.style.width = ripple.style.height = size + 'px';
            ripple.style.left = x + 'px';
            ripple.style.top = y + 'px';

            btn.appendChild(ripple);

            setTimeout(function() {
                if (ripple.parentNode) {
                    ripple.parentNode.removeChild(ripple);
                }
            }, 600);
        }, { passive: true });
    }

    /**
     * Dynamic Sticky Topbar Elevation on Window Scroll
     */
    function initScrollElevation() {
        const topbars = document.querySelectorAll('.app-topbar, .mobile-topbar');
        if (topbars.length === 0) return;

        let ticking = false;

        function checkScroll() {
            const isScrolled = window.scrollY > 12;
            topbars.forEach(function(tb) {
                if (isScrolled) {
                    tb.classList.add('is-scrolled');
                } else {
                    tb.classList.remove('is-scrolled');
                }
            });
            ticking = false;
        }

        window.addEventListener('scroll', function() {
            if (!ticking) {
                window.requestAnimationFrame(checkScroll);
                ticking = true;
            }
        }, { passive: true });

        // Initial check
        checkScroll();
    }

    // 8. Global Modal Image Preview Helper
    function showImageModal(src, title) {
        let modal = document.getElementById('globalImageModal');
        if (!modal) {
            const modalHtml = `
            <div class="modal fade" id="globalImageModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                        <div class="modal-header bg-dark text-white px-4 py-3">
                            <h6 class="modal-title fw-bold text-white mb-0" id="globalImageTitle">Pratinjau Gambar</h6>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-0 text-center bg-black">
                            <img src="" id="globalImageSrc" class="img-fluid" style="max-height: 80vh; object-fit: contain;" loading="lazy" decoding="async">
                        </div>
                    </div>
                </div>
            </div>`;
            document.body.insertAdjacentHTML('beforeend', modalHtml);
            modal = document.getElementById('globalImageModal');
        }
        
        document.getElementById('globalImageTitle').textContent = title || 'Pratinjau Gambar';
        document.getElementById('globalImageSrc').src = src;
        if (window.bootstrap && bootstrap.Modal) {
            const bsModal = bootstrap.Modal.getOrCreateInstance(modal);
            bsModal.show();
        }
    }

    window.showImageModal = showImageModal;

})();

