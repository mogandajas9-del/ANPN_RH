/** Charge, filtre et prévisualise les documents de la GED. */
    const filterAgent = document.getElementById('filterAgent');
    const filterType = document.getElementById('filterType');
    const logsBody = document.getElementById('documentsTableBody');
    const pageInput = document.getElementById('gedPageInput');
    const pageTotal = document.getElementById('gedPageTotal');
    const pagePrev = document.getElementById('gedPagePrev');
    const pageNext = document.getElementById('gedPageNext');
    const refreshButton = document.getElementById('btnRefreshDocs');
    const viewerModal = document.getElementById('gedDocumentViewerModal');
    const viewerContent = document.getElementById('gedDocumentViewerContent');
    let page = 1;
    let totalPages = 1;

    function openDocumentViewer(link) {
        if (!viewerModal || !viewerContent) return;
        const url = link.href;
        const name = link.dataset.documentName || 'Document';
        const extension = url.split('?')[0].split('.').pop().toLowerCase();
        viewerContent.innerHTML = '<div class="document-viewer-loading"><span class="page-loading-spinner" aria-hidden="true"></span><span>Chargement du document...</span></div>';
        const loading = viewerContent.querySelector('.document-viewer-loading');
        if (extension === 'pdf') {
            const frame = document.createElement('iframe');
            frame.src = url;
            frame.title = name;
            frame.className = 'document-viewer-frame';
            frame.addEventListener('load', () => loading?.remove(), { once: true });
            viewerContent.appendChild(frame);
        } else if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(extension)) {
            const image = document.createElement('img');
            image.src = url;
            image.alt = name;
            image.className = 'document-viewer-image';
            image.addEventListener('load', () => loading?.remove(), { once: true });
            viewerContent.appendChild(image);
        } else {
            loading?.remove();
            const message = document.createElement('p');
            message.className = 'text-muted';
            message.textContent = 'Ce type de document ne peut pas être prévisualisé.';
            viewerContent.appendChild(message);
        }
        viewerModal.classList.add('open');
    }

    async function loadDocs() {
        logsBody.innerHTML = '<tr><td colspan="5" class="table-loading"><i class="bi bi-arrow-repeat bi-spin"></i> Chargement...</td></tr>';
        const params = new URLSearchParams({
            page,
            per_page: 25,
            agent: filterAgent.value,
            type_id: filterType.value,
        });
        try {
            const result = await ANPN.fetchJSON('api/documents_list?' + params.toString());
            if (!result.data.length) {
                logsBody.innerHTML = '<tr><td colspan="5" class="table-empty"><i class="bi bi-info-circle"></i> Aucun document trouvé.</td></tr>';
            } else {
                logsBody.innerHTML = result.data.map(d => `
                    <tr>
                        <td>${d.date_ajout}</td>
                        <td>${d.nom} ${d.prenom}</td>
                        <td>${d.type_doc}</td>
                        <td>${d.nom_doc}</td>
                        <td class="ged-document-actions">
                            <a class="record-action-button document-view-link" href="${d.url}" data-document-name="${d.nom_doc}" title="Visualiser le document" aria-label="Visualiser le document"><i class="bi bi-eye"></i></a>
                            <a class="record-action-button" href="${d.url}" download title="Télécharger le document" aria-label="Télécharger le document"><i class="bi bi-download"></i></a>
                        </td>
                    </tr>
                `).join('');
            }
            page = result.page;
            totalPages = result.total_pages;
            if (pageInput) {
                pageInput.value = page;
            }
            if (pageTotal) {
                pageTotal.textContent = totalPages;
            }
            if (pagePrev) {
                pagePrev.classList.toggle('disabled', page <= 1);
            }
            if (pageNext) {
                pageNext.classList.toggle('disabled', page >= totalPages);
            }
        } catch (err) {
            logsBody.innerHTML = `<tr><td colspan="5" class="table-empty">Erreur : ${err.message}</td></tr>`;
        }
    }

    // Expose le rafraîchissement pour que le dossier agent puisse notifier la GED
    // sans recharger la page ni perdre les filtres courants.
    window.ANPN = window.ANPN || {};
    window.ANPN.refreshGedDocuments = loadDocs;
    document.addEventListener('anpn:document-changed', () => {
        loadDocs();
    });

    function setTypeOptions(types) {
        if (!filterType) return;
        filterType.innerHTML = '';
        filterType.appendChild(new Option('Tous', ''));
        types.forEach(type => filterType.appendChild(new Option(type.libelle, type.id)));
    }

    async function loadTypeOptions() {
        try {
            const result = await ANPN.fetchJSON('api/lookups');
            setTypeOptions(result.document_types || []);
        } catch (err) {
            console.error('Impossible de charger les types de document', err);
        }
    }

    if (window.ANPN && typeof window.ANPN.registerTabRefresher === 'function') {
        window.ANPN.registerTabRefresher('ged', async function () {
            await loadTypeOptions();
            await loadDocs();
            return true;
        });
    }

    [filterAgent, filterType].forEach(input => {
        if (!input) return;
        input.addEventListener('input', ANPN.debounce(() => { page = 1; loadDocs(); }, 300));
    });

    if (refreshButton) refreshButton.addEventListener('click', loadDocs);
    document.addEventListener('click', event => {
        const link = event.target.closest('.document-view-link');
        if (!link) return;
        event.preventDefault();
        openDocumentViewer(link);
    });
    document.querySelectorAll('[data-close-modal="gedDocumentViewerModal"]').forEach(button => {
        button.addEventListener('click', () => viewerModal?.classList.remove('open'));
    });
    viewerModal?.addEventListener('click', event => {
        if (event.target === viewerModal) viewerModal.classList.remove('open');
    });
    if (pagePrev) pagePrev.addEventListener('click', () => { if (page > 1) { page--; loadDocs(); } });
    if (pageNext) pageNext.addEventListener('click', () => { if (page < totalPages) { page++; loadDocs(); } });
    if (pageInput) pageInput.addEventListener('change', () => {
        let requested = Math.max(1, Math.min(totalPages, Number.parseInt(pageInput.value, 10) || 1));
        page = requested;
        loadDocs();
    });

    if (filterType) await loadTypeOptions();
await loadDocs();
