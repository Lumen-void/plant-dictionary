(() => {
    const appConfig = window.PlantApp || {};
    const categoriesMap = appConfig.mainCategoriesByPrimary || {};

    const q = (selector, root = document) => root.querySelector(selector);
    const qa = (selector, root = document) => Array.from(root.querySelectorAll(selector));

    const renderDependentMainSelect = (primarySelectId, mainSelectId, selectedId = '') => {
        const primarySelect = document.getElementById(primarySelectId);
        const mainSelect = document.getElementById(mainSelectId);

        if (!primarySelect || !mainSelect) {
            return;
        }

        const populate = (targetSelectedId = '') => {
            const primaryId = String(primarySelect.value || '');
            const options = categoriesMap[primaryId] || [];

            mainSelect.innerHTML = '';

            const defaultOption = document.createElement('option');
            defaultOption.value = mainSelectId === 'searchMainCategory' ? '0' : '';
            defaultOption.textContent = mainSelectId === 'searchMainCategory' ? 'All' : 'Select';
            mainSelect.appendChild(defaultOption);

            options.forEach((option) => {
                const node = document.createElement('option');
                node.value = String(option.id);
                node.textContent = option.name;
                if (String(option.id) === String(targetSelectedId)) {
                    node.selected = true;
                }
                mainSelect.appendChild(node);
            });
        };

        populate(selectedId);
        primarySelect.addEventListener('change', () => populate(''));
    };

    const initTemperatureValidation = () => {
        const plantForm = document.getElementById('plantForm');
        if (!plantForm) {
            return;
        }

        plantForm.addEventListener('submit', (event) => {
            const minField = document.getElementById('tempMin');
            const maxField = document.getElementById('tempMax');

            if (!minField || !maxField) {
                return;
            }

            const minValue = minField.value.trim();
            const maxValue = maxField.value.trim();

            if (minValue !== '' && maxValue !== '') {
                const min = Number(minValue);
                const max = Number(maxValue);

                if (!Number.isNaN(min) && !Number.isNaN(max) && min > max) {
                    event.preventDefault();
                    window.alert('Temperature range is invalid. Minimum cannot be greater than maximum.');
                }
            }
        });
    };

    const initAlerts = () => {
        qa('.alert').forEach((alertNode) => {
            window.setTimeout(() => {
                alertNode.style.transition = 'opacity 260ms ease, transform 260ms ease';
                alertNode.style.opacity = '0';
                alertNode.style.transform = 'translateY(-4px)';
                window.setTimeout(() => {
                    alertNode.remove();
                }, 260);
            }, 5600);
        });
    };

    const initNavToggle = () => {
        const header = q('[data-site-header]');
        const toggle = q('[data-nav-toggle]', header || document);

        if (!header || !toggle) {
            return;
        }

        const setOpen = (open) => {
            header.classList.toggle('nav-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.textContent = open ? 'Close' : 'Menu';
        };

        toggle.addEventListener('click', () => {
            setOpen(!header.classList.contains('nav-open'));
        });

        document.addEventListener('click', (event) => {
            if (window.innerWidth > 920) {
                return;
            }
            if (!header.classList.contains('nav-open')) {
                return;
            }
            if (!header.contains(event.target)) {
                setOpen(false);
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && header.classList.contains('nav-open')) {
                setOpen(false);
            }
        });

        window.addEventListener('resize', () => {
            if (window.innerWidth > 920) {
                setOpen(false);
            }
        });

        setOpen(false);
    };

    const initSearchEnhancements = () => {
        qa('.search-form').forEach((form) => {
            const fieldGrid = q('.grid.grid-3', form);
            if (!fieldGrid) {
                return;
            }

            const fields = Array.from(fieldGrid.children).filter((node) => node.classList && node.classList.contains('field'));
            if (fields.length < 7) {
                return;
            }

            const advancedFields = fields.slice(3);
            let expanded = false;

            const hasActiveValue = (field) => {
                const controls = qa('input, select, textarea', field);
                return controls.some((control) => {
                    if (control.type === 'checkbox' || control.type === 'radio') {
                        return control.checked;
                    }
                    return String(control.value || '').trim() !== '';
                });
            };

            if (advancedFields.some(hasActiveValue)) {
                expanded = true;
            }

            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'btn btn-secondary btn-small search-toggle';

            const summary = document.createElement('span');
            summary.className = 'filter-summary';

            const applyState = () => {
                advancedFields.forEach((field) => {
                    field.hidden = !expanded;
                });

                toggle.textContent = expanded ? 'Hide Advanced Filters' : 'Show Advanced Filters';

                const activeCount = advancedFields.filter(hasActiveValue).length;
                if (activeCount > 0) {
                    summary.hidden = false;
                    summary.textContent = `Advanced filters active: ${activeCount}`;
                } else {
                    summary.hidden = true;
                    summary.textContent = '';
                }
            };

            toggle.addEventListener('click', () => {
                expanded = !expanded;
                applyState();
            });

            form.insertBefore(toggle, fieldGrid);
            const searchActions = q('.search-actions', form);
            if (searchActions) {
                form.insertBefore(summary, searchActions);
            } else {
                form.appendChild(summary);
            }

            applyState();
        });
    };

    const initUploadPreview = () => {
        const fileInput = q('input[name="images[]"]');
        if (!fileInput) {
            return;
        }

        const field = fileInput.closest('.field') || fileInput.parentElement;
        if (!field) {
            return;
        }

        const previewGrid = document.createElement('div');
        previewGrid.className = 'upload-preview-grid';
        field.appendChild(previewGrid);

        const render = () => {
            previewGrid.innerHTML = '';
            const files = Array.from(fileInput.files || []);
            if (files.length === 0) {
                return;
            }

            files.slice(0, 24).forEach((file) => {
                if (!file.type.startsWith('image/')) {
                    return;
                }

                const src = URL.createObjectURL(file);
                const card = document.createElement('article');
                card.className = 'upload-preview-card';

                const image = document.createElement('img');
                image.src = src;
                image.alt = file.name;
                image.addEventListener('load', () => {
                    URL.revokeObjectURL(src);
                }, { once: true });

                const name = document.createElement('p');
                name.textContent = file.name;

                card.appendChild(image);
                card.appendChild(name);
                previewGrid.appendChild(card);
            });
        };

        fileInput.addEventListener('change', render);
    };

    const initImageLightbox = () => {
        const images = qa('.gallery-item img, .existing-images img, .record-card > img');
        if (images.length === 0) {
            return;
        }

        const lightbox = document.createElement('div');
        lightbox.className = 'image-lightbox';
        lightbox.innerHTML = '<button type="button" class="image-lightbox-close">Close</button><img alt="Preview">';

        const closeButton = q('.image-lightbox-close', lightbox);
        const previewImage = q('img', lightbox);

        const close = () => {
            lightbox.classList.remove('is-open');
            window.setTimeout(() => {
                previewImage.removeAttribute('src');
                previewImage.alt = 'Preview';
            }, 160);
        };

        const open = (src, alt) => {
            if (!src) {
                return;
            }
            previewImage.src = src;
            previewImage.alt = alt || 'Preview';
            lightbox.classList.add('is-open');
        };

        images.forEach((image) => {
            image.loading = image.loading || 'lazy';
            image.addEventListener('click', (event) => {
                const anchor = image.closest('a.gallery-item');
                if (anchor) {
                    event.preventDefault();
                }
                open(image.currentSrc || image.src, image.alt || 'Preview');
            });
        });

        closeButton.addEventListener('click', close);
        lightbox.addEventListener('click', (event) => {
            if (event.target === lightbox) {
                close();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && lightbox.classList.contains('is-open')) {
                close();
            }
        });

        document.body.appendChild(lightbox);
    };

    const initRevealAnimations = () => {
        const targets = qa('.card, .record-card, .quick-action, .stat-card, .table-wrap');
        if (targets.length === 0) {
            return;
        }

        targets.forEach((target) => target.classList.add('reveal-ready'));

        if (!('IntersectionObserver' in window)) {
            targets.forEach((target) => target.classList.add('is-visible'));
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, {
            threshold: 0.12,
            rootMargin: '0px 0px -40px 0px',
        });

        targets.forEach((target) => observer.observe(target));
    };

    const isEditable = (element) => {
        if (!element) {
            return false;
        }

        const tag = String(element.tagName || '').toLowerCase();
        return tag === 'input' || tag === 'textarea' || element.isContentEditable;
    };

    const initShortcuts = () => {
        document.addEventListener('keydown', (event) => {
            if (event.key !== '/') {
                return;
            }

            if (isEditable(event.target)) {
                return;
            }

            const searchInput = q('input[name="q"]') || q('input[type="search"]');
            if (!searchInput) {
                return;
            }

            event.preventDefault();
            searchInput.focus();
            if (typeof searchInput.select === 'function') {
                searchInput.select();
            }
        });
    };

    renderDependentMainSelect('primaryCategory', 'mainCategory', String(appConfig.selectedMainCategoryId || ''));
    renderDependentMainSelect('searchPrimaryCategory', 'searchMainCategory', String(appConfig.searchMainCategoryId || ''));

    initTemperatureValidation();
    initAlerts();
    initNavToggle();
    initSearchEnhancements();
    initUploadPreview();
    initImageLightbox();
    initRevealAnimations();
    initShortcuts();
})();
