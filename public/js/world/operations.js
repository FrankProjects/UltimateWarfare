/**
 * Operation mode logic: select operation, highlight eligible regions, select units, execute.
 * Depends on: notifications.js, build.js (WorldBuild), WorldApp.worldMap
 */
(function () {
    let operationMode = false;
    let operationTargetRegion = null;
    let selectedOperation = null;
    let operationEligibleRegionIds = new Set();
    let currentOperationSource = null;

    const selectOperationModal = document.getElementById('selectOperationModal');
    const operationsContainer = document.getElementById('operationsContainer');
    const operationModeBanner = document.getElementById('operationModeBanner');

    const operationUnitsModal = document.getElementById('operationUnitsModal');
    const confirmOperationBtn = document.getElementById('confirmOperationBtn');

    const operationResultsModal = document.getElementById('operationResultsModal');
    const operationResultsContainer = document.getElementById('operationResultsContainer');

    document.getElementById('cancelOperationModeBtn').onclick = cancelOperationMode;

    confirmOperationBtn.onclick = executeOperation;

    function getDefaultTileClick() {
        return WorldApp.defaultTileClick;
    }

    // Step 1: Show available operations for target region
    async function startOperation(enemyRegion) {
        const enemyInstance = bootstrap.Modal.getInstance(document.getElementById('enemyRegionModal'));
        if (enemyInstance) enemyInstance.hide();
        operationTargetRegion = enemyRegion;

        document.getElementById('operationTargetInfo').textContent =
            enemyRegion.x + ',' + enemyRegion.y + ' (' + enemyRegion.ownerName + ')';

        operationsContainer.innerHTML = '<div class="build-loading">Loading operations...</div>';
        bootstrap.Modal.getOrCreateInstance(selectOperationModal).show();

        try {
            const response = await fetch('/game/api/operation/list/' + enemyRegion.id);
            const result = await response.json();

            if (!result.success) {
                operationsContainer.innerHTML = html`<div class="build-loading text-negative">${result.message}</div>`;
                return;
            }

            if (result.operations.length === 0) {
                operationsContainer.innerHTML = '<div class="build-loading">No operations available. Research new technologies to unlock operations.</div>';
                return;
            }

            renderOperationsList(result.operations);
        } catch (error) {
            console.error('Error loading operations:', error);
            operationsContainer.innerHTML = '<div class="build-loading text-negative">Failed to load operations</div>';
        }
    }

    function successChanceClass(successChance) {
        if (successChance >= 70) return 'text-positive';
        return successChance >= 40 ? 'text-orange' : 'text-negative';
    }

    function renderOperationsList(operations) {
        operationsContainer.innerHTML = '';
        operations.forEach(function (op) {
            const cost = op.unitName ? op.cost : op.totalCost;
            const card = document.createElement('div');
            card.className = 'build-unit-card';
            card.innerHTML = html`
                <div class="build-unit-header">
                    <img src="${WorldApp.imageBasePath}/operations/${op.image}" alt="${op.name}" class="build-unit-image">
                    <div class="build-unit-name">${op.name} <span class="build-unit-info-icon">i</span></div>
                </div>
                <dl class="operation-stats">
                    <div><dt>${op.successChanceLabel}</dt>
                    <dd class="${successChanceClass(op.successChance)}">${op.counterResearch && 'up to '}${op.successChance}%</dd></div>
                    <div><dt>Cost</dt><dd>$${cost.toLocaleString('en-US')}${op.unitName && ' per unit'}</dd></div>
                    ${op.unitName && html`<div><dt>Unit</dt><dd>${op.unitName}</dd></div>`}
                    <div><dt>Range</dt><dd>${op.maxDistance} ${op.maxDistance === 1 ? 'region' : 'regions'}</dd></div>
                </dl>
                <div class="build-unit-actions">
                    <button type="button" class="build-action-btn build-action-primary">Select</button>
                </div>`;

            WorldBuild.bindInfoTooltip(card.querySelector('.build-unit-info-icon'), {
                name: op.name,
                description: op.description,
                imageDir: 'operations/',
                image: op.image
            });
            card.querySelector('.build-action-primary').onclick = function () { selectOperationAndHighlight(op); };
            operationsContainer.appendChild(card);
        });
    }

    // Step 2: Select operation, fetch eligible regions, highlight them
    async function selectOperationAndHighlight(operation) {
        bootstrap.Modal.getInstance(selectOperationModal).hide();
        selectedOperation = operation;
        showNotification('Loading eligible regions for ' + operation.name + '...', 'info');

        try {
            const response = await fetch('/game/api/operation/eligible-regions/' + operationTargetRegion.id + '/' + operation.slug);
            const result = await response.json();

            if (!result.success) {
                showNotification(result.message || 'Failed to load eligible regions', 'error');
                return;
            }

            if (result.eligibleRegions.length === 0) {
                const message = operation.unitName
                    ? 'No regions in range with the required units (' + operation.unitName + '). Move units closer or build more.'
                    : 'No regions in range. The target is beyond your operation\'s maximum distance of ' + operation.maxDistance + '.';
                showNotification(message, 'error');
                return;
            }

            // Unit-less ops (spy operations): auto-pick the closest source region and skip the
            // on-map source-pick step entirely — there's no decision for the player to make.
            if (!operation.unitName) {
                const closest = result.eligibleRegions.reduce(function (best, r) {
                    return r.distance < best.distance ? r : best;
                });
                showOperationUnitsModal({ id: closest.regionId, x: closest.x, y: closest.y });
                return;
            }

            enterOperationMode(result.eligibleRegions);
        } catch (error) {
            console.error('Error loading eligible regions:', error);
            showNotification('An error occurred. Please try again.', 'error');
        }
    }

    function enterOperationMode(eligibleRegions) {
        operationMode = true;
        operationEligibleRegionIds = new Set(eligibleRegions.map(function (r) { return r.regionId; }));

        const worldMap = WorldApp.worldMap;
        worldMap.sectors.forEach(function (region) {
            region._attackEligible = operationEligibleRegionIds.has(region.id);
            region._attackTarget = (region.id === operationTargetRegion.id);
        });

        worldMap.config.onTileClick = function (region) {
            if (region._attackEligible) {
                showOperationUnitsModal(region);
            } else if (region._attackTarget) {
                cancelOperationMode();
            } else {
                showNotification('This region cannot launch the operation. Select a highlighted region.', 'error');
            }
        };

        worldMap.render();
        operationModeBanner.style.display = 'flex';
        document.getElementById('operationModeText').textContent =
            selectedOperation.name + ': Select one of ' + eligibleRegions.length + ' highlighted region(s) to launch from. Click target or press Escape to cancel.';
    }

    function cancelOperationMode() {
        const wasOperationMode = operationMode;
        operationMode = false;
        operationTargetRegion = null;
        selectedOperation = null;
        operationEligibleRegionIds.clear();
        currentOperationSource = null;

        const worldMap = WorldApp.worldMap;
        worldMap.sectors.forEach(function (region) {
            delete region._attackEligible;
            delete region._attackTarget;
        });

        worldMap.config.onTileClick = getDefaultTileClick();
        worldMap.render();
        operationModeBanner.style.display = 'none';
        if (wasOperationMode) {
            showNotification('Operation cancelled.', 'info');
        }
    }

    // Step 3: Show unit selection for chosen source region
    async function showOperationUnitsModal(sourceRegion) {
        currentOperationSource = sourceRegion;

        document.getElementById('operationUnitsName').textContent = selectedOperation.name;
        document.getElementById('operationUnitsInfo').innerHTML = html`<strong>Launching from:</strong> ${sourceRegion.x}, ${sourceRegion.y}
            &rarr; <strong>Target:</strong> ${operationTargetRegion.x}, ${operationTargetRegion.y}
            (${operationTargetRegion.ownerName})
            <p class="uw-actions">${selectedOperation.description}</p>`;

        const container = document.getElementById('operationUnitsContainer');
        container.innerHTML = '<div class="build-loading">Loading...</div>';
        confirmOperationBtn.disabled = false;
        confirmOperationBtn.textContent = 'Launch Operation';
        bootstrap.Modal.getOrCreateInstance(operationUnitsModal).show();

        try {
            const response = await fetch(
                '/game/api/operation/units/' + operationTargetRegion.id + '/' + selectedOperation.slug + '/' + sourceRegion.id
            );
            const result = await response.json();

            if (!result.success) {
                container.innerHTML = html`<div class="build-loading text-negative">${result.message}</div>`;
                return;
            }

            renderOperationUnits(result);
        } catch (error) {
            console.error('Error loading operation units:', error);
            container.innerHTML = '<div class="build-loading text-negative">Failed to load unit data</div>';
        }
    }

    function renderOperationUnits(data) {
        const container = document.getElementById('operationUnitsContainer');
        const counterResearch = selectedOperation.counterResearch;
        const successChance = html`<p>${selectedOperation.successChanceLabel}: <strong>${selectedOperation.successChance}%</strong></p>
            ${counterResearch && html`<p class="uw-hint">Lower if the target has researched ${counterResearch}.</p>`}`;

        if (!data.unitName) {
            container.innerHTML = html`<div class="operation-unit-select">
                <p>Cost: <strong>$${data.totalCost.toLocaleString('en-US')}</strong></p>
                ${successChance}
                <input type="hidden" id="operationAmount" value="1">
            </div>`;
            return;
        }

        const maxAffordable = data.costPerUnit > 0 ? Math.floor(data.playerCash / data.costPerUnit) : data.available;
        const maxSend = Math.min(data.available, maxAffordable);

        container.innerHTML = html`<div class="operation-unit-select">
            <p><strong>${data.unitName}</strong></p>
            <p>Available: <strong>${data.available}</strong></p>
            <p>Cost: $${data.costPerUnit.toLocaleString('en-US')} per unit</p>
            ${successChance}
            <p>Your cash: $${data.playerCash.toLocaleString('en-US')}</p>
            ${maxAffordable < data.available && html`<p class="text-orange uw-hint">You can afford up to ${maxAffordable} units</p>`}
            <div class="message-form-group uw-actions">
                <label for="operationAmount">Amount (max ${maxSend})</label>
                <input type="number" id="operationAmount" class="form-control" min="1" max="${maxSend}" value="1">
            </div>
            <p id="operationTotalCost" class="operation-total-cost">Total cost: $${data.costPerUnit.toLocaleString('en-US')}</p>
        </div>`;

        const amountInput = document.getElementById('operationAmount');
        const totalCostEl = document.getElementById('operationTotalCost');
        amountInput.addEventListener('input', function () {
            let val = parseInt(amountInput.value) || 0;
            if (val > maxSend) { val = maxSend; amountInput.value = val; }
            if (val < 0) { val = 0; amountInput.value = val; }
            totalCostEl.textContent = 'Total cost: $' + (val * data.costPerUnit).toLocaleString('en-US');
        });
    }

    // Step 4: Execute the operation
    async function executeOperation() {
        const amountInput = document.getElementById('operationAmount');
        const amount = parseInt(amountInput.value) || 0;

        if (amount < 1) {
            showNotification('Enter at least 1 unit', 'error');
            return;
        }

        confirmOperationBtn.disabled = true;
        confirmOperationBtn.textContent = 'Executing...';

        try {
            const response = await fetch(
                '/game/api/operation/execute/' + operationTargetRegion.id + '/' + selectedOperation.slug + '/' + currentOperationSource.id,
                {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ amount: amount })
                }
            );
            const result = await response.json();

            bootstrap.Modal.getInstance(operationUnitsModal).hide();

            if (result.success) {
                // Update cash display
                ResourceTicker.set({ cash: result.newCash });
                ResourceTicker.refresh();

                // Add bombardment cooldown arc if present
                if (result.bombardmentCooldown && WorldApp.worldMap) {
                    WorldApp.worldMap.bombardmentManager.addBombardment(result.bombardmentCooldown);
                }

                // A nuclear strike takes the region from its owner
                if (result.releasedRegion) {
                    WorldModals.applyRegionRelease(result.releasedRegion.id, result.releasedRegion.falloutUntil);
                }

                cancelOperationMode();
                showOperationResults(result.results);
            } else {
                showNotification(result.message || 'Operation failed', 'error');
                confirmOperationBtn.disabled = false;
                confirmOperationBtn.textContent = 'Launch Operation';
            }
        } catch (error) {
            console.error('Error executing operation:', error);
            showNotification('An error occurred. Please try again.', 'error');
            confirmOperationBtn.disabled = false;
            confirmOperationBtn.textContent = 'Launch Operation';
        }
    }

    function formatRelativeTime(unixSeconds) {
        const diff = Math.max(0, Math.floor(Date.now() / 1000) - unixSeconds);
        if (diff < 60) return 'just now';
        if (diff < 3600) {
            const m = Math.floor(diff / 60);
            return m + (m === 1 ? ' minute ago' : ' minutes ago');
        }
        if (diff < 86400) {
            const h = Math.floor(diff / 3600);
            return h + (h === 1 ? ' hour ago' : ' hours ago');
        }
        const d = Math.floor(diff / 86400);
        return d + (d === 1 ? ' day ago' : ' days ago');
    }

    function showOperationResults(entries) {
        const root = document.createElement('div');
        root.className = 'operation-results-log';

        let currentSection = null;
        let currentTable = null;

        function closeSection() {
            currentSection = null;
            currentTable = null;
        }

        entries.forEach(function (entry) {
            if (!entry || typeof entry !== 'object') return;
            const type = entry.type;

            if (type === 'line') {
                closeSection();
                const p = document.createElement('p');
                p.className = 'op-line';
                p.textContent = entry.text || '';
                root.appendChild(p);
                return;
            }

            if (type === 'section') {
                closeSection();
                currentSection = document.createElement('div');
                currentSection.className = 'op-section';
                const title = document.createElement('div');
                title.className = 'op-section-title';
                title.textContent = entry.title || '';
                currentSection.appendChild(title);
                root.appendChild(currentSection);
                return;
            }

            if (type === 'row') {
                if (currentSection === null) return;
                if (currentTable === null) {
                    currentTable = document.createElement('table');
                    currentTable.className = 'op-section-table';
                    currentSection.appendChild(currentTable);
                }
                const tr = document.createElement('tr');
                const tdLabel = document.createElement('td');
                tdLabel.textContent = entry.label || '';
                const tdValue = document.createElement('td');
                tdValue.textContent = entry.value || '';
                tr.appendChild(tdLabel);
                tr.appendChild(tdValue);
                currentTable.appendChild(tr);
                return;
            }

            if (type === 'empty') {
                if (currentSection === null) return;
                const div = document.createElement('div');
                div.className = 'op-section-empty';
                div.textContent = entry.text || '';
                currentSection.appendChild(div);
                return;
            }

            if (type === 'report') {
                if (currentSection === null) return;
                const card = document.createElement('div');
                card.className = 'op-report';
                const time = document.createElement('div');
                time.className = 'op-report-time';
                time.textContent = formatRelativeTime(entry.timestamp || 0);
                const text = document.createElement('div');
                text.className = 'op-report-text';
                text.textContent = entry.text || '';
                card.appendChild(time);
                card.appendChild(text);
                currentSection.appendChild(card);
                return;
            }

            if (type === 'failure') {
                closeSection();
                const p = document.createElement('p');
                p.className = 'op-failure';
                p.textContent = entry.text || '';
                root.appendChild(p);
                return;
            }
        });

        operationResultsContainer.innerHTML = '';
        operationResultsContainer.appendChild(root);
        bootstrap.Modal.getOrCreateInstance(operationResultsModal).show();
    }

    // Escape key handler
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && operationMode) {
            cancelOperationMode();
        }
    });

    // Expose globally
    window.WorldOperations = {
        startOperation: startOperation
    };
})();
