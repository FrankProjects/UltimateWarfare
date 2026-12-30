/**
 * Fleet overview modal logic.
 */
(function () {
    const fleetModal = document.getElementById('fleetOverviewModal');
    const fleetContainer = document.getElementById('fleetOverviewContainer');

    let allFleets = [];
    let timerInterval = null;

    fleetModal.addEventListener('hidden.bs.modal', function () {
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }
    });

    function show() {
        bootstrap.Modal.getOrCreateInstance(fleetModal).show();
        loadFleets();
    }

    async function loadFleets() {
        fleetContainer.innerHTML = '<div class="build-loading">Loading fleet data...</div>';

        try {
            const response = await fetch('/game/api/fleet/overview');
            const result = await response.json();

            if (result.success) {
                allFleets = result.fleets;
                renderFleets();
                startTimers();
            } else {
                fleetContainer.innerHTML = '<div class="build-loading text-negative">Failed to load fleet data</div>';
            }
        } catch (error) {
            console.error('Error loading fleets:', error);
            fleetContainer.innerHTML = '<div class="build-loading text-negative">Failed to load fleet data</div>';
        }
    }

    function renderFleets() {
        if (allFleets.length === 0) {
            fleetContainer.innerHTML = '<div class="build-loading">No fleets sent out</div>';
            return;
        }

        const fleetRow = function (fleet) {
            const unitsHtml = fleet.units.map(function (u, index) {
                return html`${index > 0 && html`<br>`}${u.amount} ${u.name}`;
            });

            const timeHtml = fleet.hasArrived
                ? html`<b class="text-positive">Arrived!</b>`
                : html`<span class="fleet-timer" data-timeleft="${fleet.timeLeft}">${formatTime(fleet.timeLeft)}</span>`;

            const recallButton = function (below) {
                return html`<button class="fleet-action-btn recall${below ? ' fleet-action-btn-below' : ''}" data-id="${fleet.id}" data-action="recall">Recall</button>`;
            };

            let actionsHtml;
            if (!fleet.hasArrived) {
                actionsHtml = recallButton(false);
            } else if (fleet.targetIsYours || fleet.targetIsOpenSea) {
                const reinforceLabel = fleet.targetIsOpenSea ? 'Occupy' : 'Reinforce';
                actionsHtml = html`<button class="fleet-action-btn reinforce" data-id="${fleet.id}" data-action="reinforce">${reinforceLabel}</button><br>${recallButton(true)}`;
            } else if (fleet.attackCooldownLeft > 0) {
                actionsHtml = html`<button class="fleet-action-btn attack" title="Regrouping after a lost battle" disabled>Attack in <span class="fleet-timer" data-timeleft="${fleet.attackCooldownLeft}">${formatTime(fleet.attackCooldownLeft)}</span></button><br>${recallButton(true)}`;
            } else {
                actionsHtml = html`<button class="fleet-action-btn attack" data-id="${fleet.id}" data-action="attack">Attack</button><br>${recallButton(true)}`;
            }

            return html`<tr>
                <td class="text-center">${fleet.sourceX}, ${fleet.sourceY}</td>
                <td class="text-center">${fleet.targetX}, ${fleet.targetY}</td>
                <td class="text-center">${fleet.targetIsYours ? html`<span class="text-own">You</span>` : (fleet.targetOwner || 'Nobody')}</td>
                <td class="fleet-overview-units">${unitsHtml}</td>
                <td class="text-center">${fleet.morale}%</td>
                <td class="text-center">${timeHtml}</td>
                <td class="text-center">${actionsHtml}</td>
            </tr>`;
        };

        fleetContainer.innerHTML = html`<table class="uw-table">
            <tr class="uw-table-head">
                <th class="text-center">From</th>
                <th class="text-center">To</th>
                <th class="text-center">Owner</th>
                <th class="text-start">Fleet</th>
                <th class="text-center">Morale</th>
                <th class="text-center">Time Left</th>
                <th class="text-center">Actions</th>
            </tr>
            ${allFleets.map(fleetRow)}
        </table>`;

        fleetContainer.querySelectorAll('.fleet-action-btn').forEach(function (btn) {
            btn.onclick = function () {
                const fleetId = parseInt(btn.getAttribute('data-id'), 10);
                const action = btn.getAttribute('data-action');
                handleFleetAction(fleetId, action, btn);
            };
        });
    }

    async function handleFleetAction(fleetId, action, btn) {
        let url;
        if (action === 'recall') {
            url = '/game/api/fleet/recall/' + fleetId;
        } else if (action === 'reinforce') {
            url = '/game/api/fleet/reinforce/' + fleetId;
        } else if (action === 'attack') {
            url = '/game/api/fleet/attack/' + fleetId;
        } else {
            return;
        }

        btn.disabled = true;
        const originalText = btn.textContent;
        btn.textContent = '...';

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' }
            });
            const result = await response.json();

            if (result.success) {
                showNotification(result.message, 'success');
                if (action === 'attack') {
                    ResourceTicker.refresh();
                }

                if (window.WorldApp && WorldApp.worldMap) {
                    if (action === 'attack') {
                        // Update the fleet and the target region on the map (ownership and units)
                        WorldApp.worldMap.fleetManager.applyBattleResult(fleetId, result);
                    } else {
                        // Remove the fleet and update the region it landed on (which may become yours)
                        WorldApp.worldMap.fleetManager.applyFleetLanded(fleetId, result);
                    }

                    WorldApp.worldMap.render();
                }

                loadFleets();
            } else {
                showNotification(result.message || 'Action failed', 'error');
                btn.disabled = false;
                btn.textContent = originalText;
            }
        } catch (error) {
            console.error('Error performing fleet action:', error);
            showNotification('An error occurred', 'error');
            btn.disabled = false;
            btn.textContent = originalText;
        }
    }

    function startTimers() {
        if (timerInterval) {
            clearInterval(timerInterval);
        }

        timerInterval = setInterval(function () {
            const timers = fleetContainer.querySelectorAll('.fleet-timer');
            let needsRefresh = false;

            timers.forEach(function (el) {
                let timeLeft = parseInt(el.getAttribute('data-timeleft'), 10) - 1;
                if (timeLeft <= 0) {
                    timeLeft = 0;
                    needsRefresh = true;
                }
                el.setAttribute('data-timeleft', String(timeLeft));
                el.textContent = formatTime(timeLeft);
            });

            if (needsRefresh) {
                loadFleets();
            }
        }, 1000);
    }

    function formatTime(seconds) {
        if (seconds <= 0) { return 'Arrived!'; }
        const h = Math.floor(seconds / 3600);
        const m = Math.floor((seconds % 3600) / 60);
        const s = seconds % 60;
        const parts = [];
        if (h > 0) { parts.push(h + 'h'); }
        if (m > 0) { parts.push(m + 'm'); }
        parts.push(s + 's');
        return parts.join(' ');
    }

    window.WorldFleetOverview = {
        show: show
    };
})();
