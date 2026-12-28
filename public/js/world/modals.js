/**
 * Region modal handlers (buy, enemy, yours) and UI controls.
 * Depends on: notifications.js, WorldApp config, WorldBuild, WorldAttack
 */
(function () {
    const imgBase = WorldApp.imageBasePath;

    /**
     * The number of steps between two tiles, like HexGrid::distance() in PHP (odd-r offset hex grid).
     */
    function hexDistance(a, b) {
        const dq = (a.x - (a.y - (a.y & 1)) / 2) - (b.x - (b.y - (b.y & 1)) / 2);
        const dr = a.y - b.y;
        return (Math.abs(dq) + Math.abs(dr) + Math.abs(dq + dr)) / 2;
    }

    /**
     * Recalculate visibility on all sectors: owned regions with their 6 hex neighbors, or everything within the
     * range of their Radar Station. Mirrors WorldController::calculateVisibleRegions() in PHP.
     */
    function recalculateVisibility(sectors) {
        const ownRegions = sectors.filter(function (s) { return s.isYours; });

        sectors.forEach(function (s) {
            s.isVisible = ownRegions.some(function (own) {
                const range = Math.max(1, (own.units && own.units.radarRange) || 0);
                return hexDistance(own, s) <= range;
            });
        });
    }

    /**
     * Mark a region as yours on the map (after buying or conquering it) and reveal its neighbors.
     * units: the region's own unit summary, or null to keep the current units.
     */
    function applyRegionOwnership(regionId, units, newlyVisibleEnemyUnits) {
        const worldMap = WorldApp.worldMap;
        const region = WorldApp.worldRegions.find(function (r) { return r.id === regionId; });
        if (region) {
            region.hasOwner = true;
            region.isYours = true;
            region.ownerName = WorldApp.playerName;
            if (units) region.units = units;
        }

        // Recalculate fog of war with new ownership
        recalculateVisibility(WorldApp.worldRegions);

        // Apply masked enemy unit data for newly visible neighbors
        if (newlyVisibleEnemyUnits) {
            Object.keys(newlyVisibleEnemyUnits).forEach(function (id) {
                const sector = WorldApp.worldRegions.find(function (s) { return s.id === parseInt(id); });
                if (sector && !sector.isYours) {
                    sector.units = newlyVisibleEnemyUnits[id];
                }
            });
        }

        return worldMap.setSectors(WorldApp.worldRegions).then(function () { worldMap.render(); });
    }

    /**
     * Mark a region as unowned on the map, after a water region lost its last units or a nuclear strike.
     * falloutUntil: when the fallout of the nuclear strike is gone
     */
    function applyRegionRelease(regionId, falloutUntil) {
        const worldMap = WorldApp.worldMap;
        const region = WorldApp.worldRegions.find(function (r) { return r.id === regionId; });
        if (region) {
            region.hasOwner = false;
            region.isYours = false;
            region.ownerName = null;
            region.units = [];
            region.falloutUntil = falloutUntil || 0;

            // Fleets heading to a water region now sail to open sea
            worldMap.fleetManager.updateFleetTargets(regionId, false, WATER_TYPES.includes(region.type));
        }

        recalculateVisibility(WorldApp.worldRegions);

        return worldMap.setSectors(WorldApp.worldRegions).then(function () { worldMap.render(); });
    }

    /**
     * Why nobody can own a contaminated region, or false for other regions
     */
    function falloutHint(region) {
        const hours = Math.ceil(getFalloutSeconds(region) / 3600);
        return hours > 0 && html`<p class="text-orange">&#9762; This region is contaminated by nuclear fallout.
            Nobody can own it for another ${Math.floor(hours / 24)}d ${hours % 24}h.</p>`;
    }

    // ===== Open Sea Modal =====
    const openSeaModal = document.getElementById('openSeaModal');
    const sendNavalShipsBtn = document.getElementById('sendNavalShipsBtn');
    let selectedOpenSea = null;

    /**
     * Ships can only sail to open sea that shares a border with one of your regions
     */
    function isNextToYourRegion(region) {
        const offsets = region.y % 2 === 0
            ? [[-1, 0], [1, 0], [-1, -1], [0, -1], [-1, 1], [0, 1]]
            : [[-1, 0], [1, 0], [0, -1], [1, -1], [0, 1], [1, 1]];

        return offsets.some(function (offset) {
            const x = region.x + offset[0];
            const y = region.y + offset[1];
            return WorldApp.worldRegions.some(function (r) { return r.isYours && r.x === x && r.y === y; });
        });
    }

    function showOpenSeaModal(region) {
        selectedOpenSea = region;
        const imageUrl = imgBase + '/map/' + region.image;
        const canReach = isNextToYourRegion(region);
        const fallout = falloutHint(region);

        document.getElementById('openSeaModalBody').innerHTML = html`
            <div class="region-info"><div class="region-image"><img src="${imageUrl}" alt="${region.type}"></div>
            <div class="region-details">
            <p><strong>Coordinates:</strong> ${region.x}, ${region.y}</p>
            <p><strong>Type:</strong> ${region.type.replace(/_/g, ' ')}</p>
            <p class="uw-actions">Open sea can't be bought. Send naval ships here and occupy it when they arrive;
            it stays yours while you have units or Sea Mines on it.</p>
            ${fallout}
            ${!canReach && html`<p class="text-orange uw-hint-small">Your ships can only sail to open sea next to one of your regions.</p>`}
            </div></div>`;
        sendNavalShipsBtn.disabled = !canReach || fallout !== false;
        bootstrap.Modal.getOrCreateInstance(openSeaModal).show();
    }

    openSeaModal.addEventListener('hidden.bs.modal', function () { selectedOpenSea = null; });

    sendNavalShipsBtn.onclick = function () {
        if (!selectedOpenSea) return;
        const target = selectedOpenSea;
        bootstrap.Modal.getInstance(openSeaModal).hide();
        WorldSendUnits.startSendToOpenSea(target);
    };

    // ===== Buy Region Modal =====
    const modal = document.getElementById('buyRegionModal');
    const confirmBuyBtn = document.getElementById('confirmBuyBtn');
    let selectedRegion = null;
    let isBuyingRegion = false;
    let currentRegionPrice = WorldApp.regionPrice;

    function showBuyRegionModal(region) {
        selectedRegion = region;
        const fallout = falloutHint(region);
        const modalBody = document.getElementById('modalBody');
        const imageUrl = imgBase + '/map/' + region.image;

        modalBody.innerHTML = html`
            <div class="region-info"><div class="region-image"><img src="${imageUrl}" alt="${region.type}"></div>
            <div class="region-details">
            <p><strong>Coordinates:</strong> ${region.x}, ${region.y}</p>
            <p><strong>Type:</strong> ${region.type}</p>
            <p class="buy-region-price"><strong>Price:</strong> $${currentRegionPrice.toLocaleString('en-US')}</p>
            ${fallout || html`<p class="uw-actions">Do you want to buy this region?</p>
            <p class="text-orange uw-hint-small">Note: The price increases with each region you own.</p>`}
            </div></div>`;
        confirmBuyBtn.disabled = isBuyingRegion || fallout !== false;
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    modal.addEventListener('hidden.bs.modal', function () { selectedRegion = null; });

    confirmBuyBtn.onclick = async function () {
        if (!selectedRegion || isBuyingRegion) return;
        isBuyingRegion = true;
        confirmBuyBtn.disabled = true;
        confirmBuyBtn.textContent = 'Buying...';

        try {
            const response = await fetch('/game/api/world/region/buy/' + selectedRegion.id, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' }
            });
            const result = await response.json();

            if (result.success) {
                applyRegionOwnership(selectedRegion.id, null, result.newlyVisibleEnemyUnits);

                ResourceTicker.set({ cash: result.newCash });

                if (result.newRegionPrice !== undefined) {
                    currentRegionPrice = result.newRegionPrice;
                }

                showNotification(result.message, 'success');
                bootstrap.Modal.getInstance(modal).hide();
            } else {
                showNotification(result.message || 'Failed to buy region', 'error');
            }
        } catch (error) {
            console.error('Error buying region:', error);
            showNotification('An error occurred while buying the region. Please try again.', 'error');
        } finally {
            isBuyingRegion = false;
            confirmBuyBtn.disabled = false;
            confirmBuyBtn.textContent = 'Buy Region';
        }
    };

    // ===== Enemy Region Modal =====
    const enemyModal = document.getElementById('enemyRegionModal');
    let selectedEnemyRegion = null;

    function showEnemyRegionModal(region) {
        selectedEnemyRegion = region;
        const enemyModalBody = document.getElementById('enemyModalBody');
        const imageUrl = imgBase + '/map/' + region.image;

        enemyModalBody.innerHTML = html`
            <div class="region-info"><div class="region-image"><img src="${imageUrl}" alt="${region.type}"></div>
            <div class="region-details">
            <p><strong>Coordinates:</strong> ${region.x}, ${region.y}</p>
            <p><strong>Type:</strong> ${region.type}</p>
            <p><strong>Owner:</strong> <a href="#" id="enemyOwnerLink" class="uw-link text-enemy">${region.ownerName}</a></p>
            </div></div>`;
        bootstrap.Modal.getOrCreateInstance(enemyModal).show();

        document.getElementById('enemyOwnerLink').onclick = function (e) {
            e.preventDefault();
            bootstrap.Modal.getInstance(enemyModal).hide();
            enemyModal.addEventListener('hidden.bs.modal', function handler() {
                enemyModal.removeEventListener('hidden.bs.modal', handler);
                WorldPlayerProfile.show(region.ownerName);
            });
        };
    }

    enemyModal.addEventListener('hidden.bs.modal', function () { selectedEnemyRegion = null; });

    // ===== Send Message Modal =====
    const sendMessageModal = document.getElementById('sendMessageModal');
    const messageSubject = document.getElementById('messageSubject');
    const messageBody = document.getElementById('messageBody');
    const confirmSendMessageBtn = document.getElementById('confirmSendMessageBtn');
    let isSendingMessage = false;

    let sendMessageToPlayer = null;

    function showSendMessageModal(playerName, subject) {
        sendMessageToPlayer = playerName;
        document.getElementById('sendMessageRecipient').textContent = playerName;
        messageSubject.value = subject || '';
        messageBody.value = '';
        confirmSendMessageBtn.disabled = false;
        confirmSendMessageBtn.textContent = 'Send Message';
        bootstrap.Modal.getOrCreateInstance(sendMessageModal).show();
    }

    // Allow messages.js to trigger reply
    if (window.WorldMessages) {
        window.WorldMessages.onReply = function (playerName, subject) {
            showSendMessageModal(playerName, subject);
        };
    }

    confirmSendMessageBtn.onclick = async function () {
        if (isSendingMessage) return;

        const subject = messageSubject.value.trim();
        const message = messageBody.value.trim();

        if (subject === '') {
            showNotification('Please type a subject', 'error');
            return;
        }
        if (message === '') {
            showNotification('Please type a message', 'error');
            return;
        }

        isSendingMessage = true;
        confirmSendMessageBtn.disabled = true;
        confirmSendMessageBtn.textContent = 'Sending...';

        try {
            const response = await fetch('/game/api/message/send', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    toPlayerName: sendMessageToPlayer,
                    subject: subject,
                    message: message
                })
            });
            const result = await response.json();

            if (result.success) {
                showNotification(result.message, 'success');
                bootstrap.Modal.getInstance(sendMessageModal).hide();
            } else {
                showNotification(result.message || 'Failed to send message', 'error');
            }
        } catch (error) {
            console.error('Error sending message:', error);
            showNotification('An error occurred while sending the message. Please try again.', 'error');
        } finally {
            isSendingMessage = false;
            confirmSendMessageBtn.disabled = false;
            confirmSendMessageBtn.textContent = 'Send Message';
        }
    };

    document.getElementById('sendMessageBtn').onclick = function () {
        if (!selectedEnemyRegion) return;
        const ownerName = selectedEnemyRegion.ownerName;
        bootstrap.Modal.getInstance(enemyModal).hide();
        enemyModal.addEventListener('hidden.bs.modal', function handler() {
            enemyModal.removeEventListener('hidden.bs.modal', handler);
            showSendMessageModal(ownerName);
        });
    };
    document.getElementById('attackBtn').onclick = function () {
        if (selectedEnemyRegion) WorldAttack.startAttackFromSelection(selectedEnemyRegion);
    };
    document.getElementById('operationBtn').onclick = function () {
        if (selectedEnemyRegion) WorldOperations.startOperation(selectedEnemyRegion);
    };

    // ===== Your Region Modal =====
    const yourModal = document.getElementById('yourRegionModal');
    let selectedYourRegion = null;

    function showYourRegionModal(region) {
        selectedYourRegion = region;
        const yourModalBody = document.getElementById('yourModalBody');
        const imageUrl = imgBase + '/map/' + region.image;

        yourModalBody.innerHTML = html`
            <div class="region-info"><div class="region-image"><img src="${imageUrl}" alt="${region.type}"></div>
            <div class="region-details">
            <p><strong>Coordinates:</strong> ${region.x}, ${region.y}</p>
            <p><strong>Type:</strong> ${region.type}</p>
            <p><strong>Owner:</strong> <span class="text-own">You</span></p>
            </div></div>`;
        bootstrap.Modal.getOrCreateInstance(yourModal).show();
    }

    yourModal.addEventListener('hidden.bs.modal', function () { selectedYourRegion = null; });

    let pendingBuildRegion = null;
    document.getElementById('buildBtn').onclick = function () {
        if (selectedYourRegion) {
            pendingBuildRegion = selectedYourRegion;
            bootstrap.Modal.getInstance(yourModal).hide();
            yourModal.addEventListener('hidden.bs.modal', function handler() {
                yourModal.removeEventListener('hidden.bs.modal', handler);
                if (pendingBuildRegion) {
                    WorldBuild.showBuildModal(pendingBuildRegion);
                    pendingBuildRegion = null;
                }
            });
        }
    };
    document.getElementById('sendUnitsBtn').onclick = function () {
        if (selectedYourRegion) {
            const region = selectedYourRegion;
            bootstrap.Modal.getInstance(yourModal).hide();
            yourModal.addEventListener('hidden.bs.modal', function handler() {
                yourModal.removeEventListener('hidden.bs.modal', handler);
                WorldSendUnits.startSendUnits(region);
            });
        }
    };

    // ===== Navigation Hamburger Menu =====
    const navMenu = document.getElementById('navMenu');
    document.getElementById('navMenuBtn').addEventListener('click', function (e) {
        e.stopPropagation();
        navMenu.classList.toggle('show');
    });

    function closeNavMenu() { navMenu.classList.remove('show'); }

    document.getElementById('navReportsBtn').onclick = function (e) { e.preventDefault(); closeNavMenu(); WorldReports.show(); };
    document.getElementById('navRegionsBtn').onclick = function (e) { e.preventDefault(); closeNavMenu(); WorldRegionOverview.show(); };
    document.getElementById('navConstructionBtn').onclick = function (e) { e.preventDefault(); closeNavMenu(); WorldConstruction.show(); };
    document.getElementById('navFleetsBtn').onclick = function (e) { e.preventDefault(); closeNavMenu(); WorldFleetOverview.show(); };
    document.getElementById('navMarketBtn').onclick = function (e) { e.preventDefault(); closeNavMenu(); WorldMarket.show(); };
    document.getElementById('navResearchBtn').onclick = function (e) { e.preventDefault(); closeNavMenu(); WorldResearch.show(); };
    document.getElementById('navFederationBtn').onclick = function (e) { e.preventDefault(); closeNavMenu(); WorldFederation.show(); };
    document.getElementById('navRankingsBtn').onclick = function (e) { e.preventDefault(); closeNavMenu(); WorldRankings.show(); };
    document.getElementById('navStatisticsBtn').onclick = function (e) { e.preventDefault(); closeNavMenu(); WorldStatistics.show(); };

    // ===== Close nav dropdown on outside click =====
    window.addEventListener('click', function (event) {
        if (navMenu.classList.contains('show')) { closeNavMenu(); }
    });

    // ===== Default tile click handler =====
    WorldApp.defaultTileClick = function (region) {
        if (!region.hasOwner && WATER_TYPES.includes(region.type)) {
            showOpenSeaModal(region);
        } else if (!region.hasOwner) {
            showBuyRegionModal(region);
        } else if (region.isYours) {
            showYourRegionModal(region);
        } else {
            showEnemyRegionModal(region);
        }
    };

    // Expose globally
    window.WorldModals = {
        applyRegionOwnership: applyRegionOwnership,
        applyRegionRelease: applyRegionRelease
    };
})();
