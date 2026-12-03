/** Initialise la carte des affectations et les actions liées aux sites. */
(function () {
    let map = null;
    const markers = [];
    let lastSites = [];
    const SITE_MARKER_COLOR = '#2c4c75';

    // ------------------------------------------------------------------
    // Référentiel de coordonnées connues (13 parcs nationaux de l'ANPN +
    // siège + principales villes du Gabon), utilisé pour pré-remplir
    // automatiquement les coordonnées d'un nouveau site à partir de son nom.
    // ------------------------------------------------------------------
    const GABON_SITES_COORDS = {
        'libreville hq':        [0.390500, 9.454400],
        'libreville':           [0.390500, 9.454400],
        'akanda':               [0.566700, 9.533300],
        'pongara':              [0.150000, 9.350000],
        'monts de cristal':     [0.750000, 10.350000],
        'ivindo':               [0.150000, 12.700000],
        'minkebe':              [1.900000, 12.500000],
        'mwagna':               [0.400000, 13.400000],
        'mwagne':               [0.400000, 13.400000],
        'lope':                 [-0.166700, 11.600000],
        'waka':                 [-1.350000, 11.200000],
        'birougou':             [-1.750000, 11.850000],
        'moukalaba doudou':     [-2.350000, 10.600000],
        'moukalaba':            [-2.350000, 10.600000],
        'loango':               [-2.100000, 9.600000],
        'mayumba':              [-3.400000, 10.650000],
        'plateaux bateke':      [-1.750000, 13.100000],
        'bateke':               [-1.750000, 13.100000],
        'port gentil':          [-0.719300, 8.781500],
        'franceville':          [-1.633300, 13.583300],
        'oyem':                 [1.600000, 11.566700],
        'moanda':               [-1.566700, 13.200000],
        'mouila':               [-1.866700, 11.050000],
        'lambarene':            [-0.700000, 10.233300],
        'tchibanga':            [-2.850000, 11.016700],
        'koulamoutou':          [-1.133300, 12.483300],
        'makokou':              [0.566700, 12.866700],
        'bitam':                [2.083300, 11.483300],
        'ndjole':               [-0.183300, 10.766700],
        'boue':                 [-0.100000, 11.933300],
        'mekambo':              [1.016700, 13.933300],
        'lastoursville':        [-0.816700, 12.700000],
        'fougamou':             [-1.216700, 10.583300],
        'gamba':                [-2.650000, 10.000000],
        'cocobeach':            [0.966700, 9.583300],
        'mitzic':               [0.783300, 11.566700],
        'mimongo':              [-1.616700, 11.616700],
        'okondja':              [-0.650000, 13.666700]
    };

    function normalizeSiteName(str) {
        return str
            .toLowerCase()
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/parc national (de |du |des |d')?/g, '')
            .replace(/\bnational park\b/g, '')
            .replace(/\bnp\b/g, '')
            .replace(/\bhq\b/g, ' hq')
            .replace(/[^a-z ]/g, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function findCoordsForName(name) {
        const norm = normalizeSiteName(name);
        if (!norm) return null;
        if (GABON_SITES_COORDS[norm]) return GABON_SITES_COORDS[norm];
        // recherche par inclusion (ex: "parc de la lope" contient "lope")
        for (const key in GABON_SITES_COORDS) {
            if (norm.includes(key) || key.includes(norm)) return GABON_SITES_COORDS[key];
        }
        return null;
    }

    function frenchSiteName(name) {
        const normalized = normalizeSiteName(name);
        const parkNames = {
            akanda: 'Parc National d’Akanda',
            pongara: 'Parc National de Pongara',
            'monts de cristal': 'Parc National des Monts de Cristal',
            ivindo: 'Parc National de l’Ivindo',
            minkebe: 'Parc National de Minkébé',
            mwagna: 'Parc National de Mwagna',
            mwagne: 'Parc National de Mwagna',
            lope: 'Parc National de la Lopé',
            waka: 'Parc National de Waka',
            birougou: 'Parc National de Birougou',
            'moukalaba doudou': 'Parc National de Moukalaba-Doudou',
            moukalaba: 'Parc National de Moukalaba-Doudou',
            loango: 'Parc National de Loango',
            mayumba: 'Parc National de Mayumba',
            'plateaux bateke': 'Parc National des Plateaux Batéké',
            bateke: 'Parc National des Plateaux Batéké',
            'libreville hq': 'Siège de l’ANPN - Libreville'
        };
        return parkNames[normalized] || name.trim();
    }

    function initMap() {
        map = L.map('affectMap', { scrollWheelZoom: true }).setView([-0.8, 11.6], 6);
        const tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 12,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);
        let tileErrorShown = false;
        tiles.on('tileerror', () => {
            if (tileErrorShown) return;
            tileErrorShown = true;
            document.getElementById('affectMap')?.classList.add('affect-map-offline');
        });
    }

    function addSiteMarker(site) {
        if (site.latitude === null || site.longitude === null) return;

        const marker = L.marker([site.latitude, site.longitude], {
            icon: L.divIcon({
                className: 'site-map-marker-icon',
                html: '<i class="bi bi-geo-alt-fill" aria-hidden="true"></i>',
                iconSize: [32, 40],
                iconAnchor: [16, 38],
                popupAnchor: [0, -36]
            }),
            title: site.nom,
            alt: site.nom
        }).addTo(map);
        marker.siteId = site.id;

        marker.bindPopup(`
            <div style="font-family: 'Segoe UI', Tahoma, sans-serif;">
                <div style="font-weight:700; color:#2c4c75; margin-bottom:4px;">${escapeHtml(site.nom)}</div>
                <div style="font-size:12px; color:#444;">
                    <i class="bi bi-people"></i> ${site.nb_agents} agent${site.nb_agents > 1 ? 's' : ''} affecté${site.nb_agents > 1 ? 's' : ''}
                </div>
                ${document.body.dataset.canWrite !== '0' ? `<button type="button" class="site-delete-button site-delete-button-popup" data-site-id="${site.id}" data-site-name="${escapeHtml(site.nom)}" title="Supprimer le site" aria-label="Supprimer le site ${escapeHtml(site.nom)}"><i class="bi bi-trash"></i> Supprimer</button>` : ''}
            </div>
        `);

        markers.push(marker);
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function renderRecap(sites, totalAgents) {
        const list = document.getElementById('affectRecapList');

        const sorted = sites.slice().sort((a, b) => b.nb_agents - a.nb_agents);

        if (!sorted.length) {
            list.innerHTML = '<li class="table-empty">Aucun site enregistré.</li>';
            return;
        }

        list.innerHTML = sorted.map(site => {
            const pct = totalAgents > 0 ? Math.round((site.nb_agents / totalAgents) * 100) : 0;
            return `
                <li class="affect-recap-item" data-id="${site.id}">
                    <span class="affect-recap-dot" style="background:${SITE_MARKER_COLOR}"></span>
                    <span class="affect-recap-name">${escapeHtml(site.nom)}</span>
                    <span class="affect-recap-bar-wrap">
                        <span class="affect-recap-bar" style="width:${pct}%; background:${SITE_MARKER_COLOR}"></span>
                    </span>
                    <span class="affect-recap-count">${site.nb_agents}</span>
                    ${document.body.dataset.canWrite !== '0' ? `<button type="button" class="site-delete-button" data-site-id="${site.id}" data-site-name="${escapeHtml(site.nom)}" title="Supprimer le site" aria-label="Supprimer le site ${escapeHtml(site.nom)}"><i class="bi bi-trash"></i></button>` : ''}
                </li>
            `;
        }).join('');

        list.querySelectorAll('.affect-recap-item').forEach(li => {
            li.addEventListener('click', () => {
                const site = sites.find(s => String(s.id) === li.dataset.id);
                if (site && site.latitude !== null && map) {
                    map.setView([site.latitude, site.longitude], 8, { animate: true });
                    const m = markers.find(marker => marker.siteId === site.id);
                    if (m) m.openPopup();
                }
            });
        });
    }

    async function loadData() {
        document.getElementById('affectMapLoading').style.display = 'flex';
        try {
            const data = await ANPN.fetchJSON('api/affectations_carte');
            lastSites = data.sites;

            markers.forEach(m => map.removeLayer(m));
            markers.length = 0;
            data.sites.forEach(addSiteMarker);

            renderRecap(data.sites, data.total_agents);

            document.getElementById('statTotalAgents').textContent = data.total_agents;
            document.getElementById('statTotalSites').textContent = data.total_sites;
            document.getElementById('statSansAffectation').textContent = data.sans_affectation;

            const top = data.sites.slice().sort((a, b) => b.nb_agents - a.nb_agents)[0];
            document.getElementById('statTopSite').textContent = top ? `${top.nom} (${top.nb_agents})` : '—';
        } catch (e) {
            document.getElementById('affectRecapList').innerHTML = `<li class="table-empty">Erreur : ${e.message}</li>`;
            ANPN.toast('Impossible de charger les données des affectations', 'error');
        } finally {
            document.getElementById('affectMapLoading').style.display = 'none';
        }
    }

    async function deleteSite(siteId, siteName) {
        if (!window.confirm(`Supprimer le site « ${siteName} » ?`)) return;
        const formData = new FormData();
        formData.append('id', siteId);
        try {
            await ANPN.fetchJSON('api/affectation_delete', { method: 'POST', body: formData });
            ANPN.toast(`Site « ${siteName} » supprimé avec succès`);
            await loadData();
        } catch (error) {
            ANPN.toast(error.message, 'error');
        }
    }

    if (window.ANPN && typeof window.ANPN.registerTabRefresher === 'function') {
        window.ANPN.registerTabRefresher('affectations', async function () {
            await loadData();
            return true;
        });
    }

    document.addEventListener('click', event => {
        const deleteButton = event.target.closest('.site-delete-button');
        if (!deleteButton) return;
        event.preventDefault();
        event.stopPropagation();
        deleteSite(deleteButton.dataset.siteId, deleteButton.dataset.siteName);
    });

    document.getElementById('btnRefreshAffectations').addEventListener('click', loadData);
    document.getElementById('btnPrintAffectations').addEventListener('click', () => window.print());

    initMap();
    loadData();

    // Le conteneur de la carte peut changer de taille (sidebar repliée) : on force Leaflet à se redimensionner
    window.addEventListener('resize', () => { if (map) map.invalidateSize(); });
    document.getElementById('btnToggleMenu')?.addEventListener('click', () => {
        setTimeout(() => { if (map) map.invalidateSize(); }, 300);
    });

    // ==================================================================
    // MODAL "Ajouter un Site" : autocomplétion des noms + mini carte
    // cliquable pour positionner manuellement le marqueur.
    // ==================================================================
    const addSiteModal = document.getElementById('addSiteModal');
    const siteNomInput = document.getElementById('siteNomInput');
    const siteLatInput = document.getElementById('siteLatInput');
    const siteLngInput = document.getElementById('siteLngInput');
    const siteCoordsHint = document.getElementById('siteCoordsHint');

    // Suggestions (datalist) construites à partir du référentiel connu
    const datalist = document.getElementById('siteSuggestions');
    const suggestionLabels = [
        'Siège de l’ANPN - Libreville', 'Parc National d’Akanda', 'Parc National de Pongara',
        'Parc National des Monts de Cristal', 'Parc National de l’Ivindo',
        'Parc National de Minkébé', 'Parc National de Mwagna', 'Parc National de la Lopé',
        'Parc National de Waka', 'Parc National de Birougou',
        'Parc National de Moukalaba-Doudou', 'Parc National de Loango',
        'Parc National de Mayumba', 'Parc National des Plateaux Batéké',
        'Port-Gentil', 'Franceville', 'Oyem', 'Moanda', 'Mouila', 'Lambaréné',
        'Tchibanga', 'Koulamoutou', 'Makokou', 'Bitam', 'Ndjolé', 'Booué',
        'Mékambo', 'Lastoursville', 'Fougamou', 'Gamba', 'Cocobeach', 'Mitzic',
        'Mimongo', 'Okondja'
    ];
    datalist.innerHTML = suggestionLabels.map(l => `<option value="${l}">`).join('');

    let siteMiniMap = null;
    let siteMiniMarker = null;

    function initSiteMiniMap() {
        if (siteMiniMap) return;
        siteMiniMap = L.map('siteMapPreview', { scrollWheelZoom: true, attributionControl: false }).setView([-0.8, 11.6], 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 12 }).addTo(siteMiniMap);
        siteMiniMap.on('click', function (e) {
            setSiteCoords(e.latlng.lat, e.latlng.lng, 'Position choisie manuellement sur la carte.');
        });
    }

    function setSiteCoords(lat, lng, hintText) {
        siteLatInput.value = lat.toFixed(6);
        siteLngInput.value = lng.toFixed(6);
        if (hintText) {
            siteCoordsHint.innerHTML = `<i class="bi bi-check-circle" style="color:#28a745;"></i> ${hintText}`;
        }
        if (siteMiniMap) {
            if (siteMiniMarker) siteMiniMap.removeLayer(siteMiniMarker);
            siteMiniMarker = L.marker([lat, lng]).addTo(siteMiniMap);
            siteMiniMap.setView([lat, lng], 7, { animate: true });
        }
    }

    siteNomInput.addEventListener('input', ANPN.debounce(function () {
        const val = siteNomInput.value.trim();
        if (!val) {
            siteCoordsHint.innerHTML = '<i class="bi bi-info-circle"></i> Tapez un nom de parc national ou de ville du Gabon pour détecter automatiquement ses coordonnées, ou cliquez directement sur la carte ci-dessous pour positionner le site.';
            return;
        }
        const coords = findCoordsForName(val);
        if (coords) {
            setSiteCoords(coords[0], coords[1], `Coordonnées détectées automatiquement pour « ${escapeHtml(val)} ».`);
        } else {
            siteCoordsHint.innerHTML = `<i class="bi bi-exclamation-triangle-fill" style="color:#e0a800;"></i> Nom non reconnu automatiquement — cliquez sur la carte ci-dessous pour positionner le site « ${escapeHtml(val)} ».`;
        }
    }, 250));

    const addSiteButton = document.getElementById('btnAddSite');
    if (addSiteButton && document.body.dataset.canWrite !== '0') {
        addSiteButton.addEventListener('click', () => {
            document.getElementById('addSiteForm').reset();
            document.getElementById('addSiteError').innerHTML = '';
            siteCoordsHint.innerHTML = '<i class="bi bi-info-circle"></i> Tapez un nom de parc national ou de ville du Gabon pour détecter automatiquement ses coordonnées, ou cliquez directement sur la carte ci-dessous pour positionner le site.';
            addSiteModal.classList.add('open');
            setTimeout(() => {
                initSiteMiniMap();
                siteMiniMap.invalidateSize();
                if (siteMiniMarker) { siteMiniMap.removeLayer(siteMiniMarker); siteMiniMarker = null; }
            }, 50);
        });
    }

    document.querySelectorAll('[data-close-modal="addSiteModal"]').forEach(btn => {
        btn.addEventListener('click', () => addSiteModal.classList.remove('open'));
    });
    addSiteModal.addEventListener('click', e => { if (e.target === addSiteModal) addSiteModal.classList.remove('open'); });

    document.getElementById('addSiteForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const errorBox = document.getElementById('addSiteError');
        errorBox.innerHTML = '';
        const formData = new FormData(this);
        formData.set('nom', frenchSiteName(String(formData.get('nom') || '')));
        try {
            const data = await ANPN.fetchJSON('api/affectation_create', { method: 'POST', body: formData });
            ANPN.toast('Site « ' + data.site.nom + ' » ajouté avec succès');
            addSiteModal.classList.remove('open');
            this.reset();
            loadData();
        } catch (err) {
            errorBox.innerHTML = `<div class="form-error">${err.message}</div>`;
        }
    });
})();
