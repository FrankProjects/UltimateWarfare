/**
 * Homepage demo map: the game's HexMap showing a fictional scenario (public/data/demo-map.json).
 * Fleet and bombardment times in the scenario are offsets in seconds; they are turned into timestamps here and
 * restarted just before they run out, so the map keeps moving. The scenario only holds the regions in view (plus a
 * margin of one region, so edge borders stay off-screen); the view is fixed and zoomed to fill the canvas with them.
 * Depends on: hex-map.js and js/map/*.
 */
(function () {
    const container = document.getElementById('demoMap');
    if (!container || typeof HexMap === 'undefined') {
        return;
    }

    const WATER_TYPES = ['deep_water', 'water', 'shallow_water'];
    const UNIT_CATEGORIES = ['buildings', 'defences', 'special', 'troops', 'navalUnits', 'airUnits', 'missiles'];
    // Restart a fleet or bombardment this many seconds before it runs out, so no fleet ever arrives
    const RESTART_MARGIN = 3;

    const text = JSON.parse(container.dataset.text);
    const info = document.getElementById('demoMapInfo');
    let worldMap = null;

    function now() {
        return Math.floor(Date.now() / 1000);
    }

    function startFleet(fleet, elapsed) {
        fleet.timestamp = now() - elapsed;
        fleet.timestampArrive = fleet.timestamp + fleet.duration;
        fleet.eta = fleet.timestampArrive - now();
        fleet.hasArrived = false;
    }

    function startBombardment(bombardment) {
        bombardment.cooldownUntil = now() + bombardment.cooldown;
        bombardment.remainingSeconds = bombardment.cooldown;
    }

    function keepMoving(data) {
        setInterval(function () {
            const time = now();

            data.fleets.concat(data.detectedFleets).forEach(function (fleet) {
                if (fleet.timestampArrive - time <= RESTART_MARGIN) {
                    startFleet(fleet, 0);
                }
            });
            data.bombardments.forEach(function (bombardment) {
                if (bombardment.cooldownUntil - time <= RESTART_MARGIN) {
                    startBombardment(bombardment);
                }
            });
        }, 500);
    }

    function element(tag, className, content) {
        const el = document.createElement(tag);
        if (className) {
            el.className = className;
        }
        if (content !== undefined) {
            el.textContent = content;
        }
        return el;
    }

    function describeUnits(region) {
        const fragment = document.createDocumentFragment();
        const units = region.units;

        if (units && units.masked) {
            const list = element('ul');
            UNIT_CATEGORIES.forEach(function (category) {
                if (units[category] !== 0) {
                    list.appendChild(element('li', null, text.unitCategories[category]));
                }
            });
            fragment.appendChild(list);
            fragment.appendChild(element('p', null, text.hiddenUnits));
            return fragment;
        }

        const details = units && units.details ? units.details : null;
        let hasUnits = false;
        UNIT_CATEGORIES.forEach(function (category) {
            if (!details || details[category].length === 0) {
                return;
            }
            hasUnits = true;
            fragment.appendChild(element('div', 'demo-map-info-category', text.unitCategories[category]));
            const list = element('ul');
            details[category].forEach(function (unit) {
                const item = element('li');
                let label = unit.name;
                if (unit.level !== undefined) {
                    label += ' (' + text.level + ' ' + unit.level + ')';
                } else if (unit.amount > 0) {
                    label = unit.amount + 'x ' + label;
                }
                item.appendChild(document.createTextNode(label));
                if (unit.inConstruction > 0) {
                    item.appendChild(element(
                        'span',
                        'demo-map-info-construction',
                        ' +' + unit.inConstruction + ' ' + text.inConstruction
                    ));
                }
                list.appendChild(item);
            });
            fragment.appendChild(list);
        });

        if (!hasUnits && region.hasOwner) {
            fragment.appendChild(element('p', null, text.noUnits));
        }

        return fragment;
    }

    function callToAction(region) {
        const isWater = WATER_TYPES.includes(region.type);
        if (region.isYours) {
            return isWater ? text.ctaYoursWater : text.ctaYours;
        }
        if (region.hasOwner) {
            return text.ctaEnemy;
        }
        return isWater ? text.ctaWater : text.ctaLand;
    }

    function showRegionInfo(region) {
        info.replaceChildren();

        const close = element('button', 'demo-map-info-close', '×');
        close.type = 'button';
        close.setAttribute('aria-label', 'Close');
        close.addEventListener('click', function () {
            info.hidden = true;
        });
        info.appendChild(close);

        info.appendChild(element('h4', null, text.regionTypes[region.type] + ' (' + region.x + ', ' + region.y + ')'));

        let owner = text.unowned;
        let ownerClass = '';
        if (region.isYours) {
            owner = text.yourRegion;
            ownerClass = ' yours';
        } else if (region.hasOwner) {
            owner = text.enemyRegion.replace('%name%', region.ownerName);
            ownerClass = ' enemy';
        }
        info.appendChild(element('div', 'demo-map-info-owner' + ownerClass, owner));

        if (region.isVisible === false) {
            info.appendChild(element('p', null, text.fog));
        } else {
            info.appendChild(describeUnits(region));
            info.appendChild(element('p', null, callToAction(region)));
        }

        const link = element('a', null, text.ctaLink + ' →');
        link.href = container.dataset.registerUrl;
        const linkParagraph = element('p');
        linkParagraph.appendChild(link);
        info.appendChild(linkParagraph);

        info.hidden = false;
    }

    /**
     * Zoom so the regions inside the margin cover the whole canvas, centered on them
     */
    function fitView(regions) {
        const camera = worldMap.cameraController.camera;
        let minX = Infinity;
        let maxX = -Infinity;
        let minY = Infinity;
        let maxY = -Infinity;
        regions.forEach(function (region) {
            const pos = worldMap.hexToPixel(region.x, region.y);
            minX = Math.min(minX, pos.x);
            maxX = Math.max(maxX, pos.x);
            minY = Math.min(minY, pos.y);
            maxY = Math.max(maxY, pos.y);
        });
        minX += worldMap.config.hexWidth;
        maxX -= worldMap.config.hexWidth;
        minY += worldMap.config.rowStepY;
        maxY -= worldMap.config.rowStepY;

        const zoom = Math.max(worldMap.canvas.width / (maxX - minX), worldMap.canvas.height / (maxY - minY));
        camera.zoom = zoom;
        camera.x = -(minX + maxX) / 2 * zoom;
        camera.y = -(minY + maxY) / 2 * zoom;
        worldMap.render();
    }

    function init() {
        fetch(container.dataset.src)
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(function (data) {
                worldMap = new HexMap('demoMapCanvas', {
                    hexSize: 40,
                    imageBasePath: container.dataset.imageBasePath,
                    overlaysEnabled: false,
                    panZoom: false,
                    onTileClick: showRegionInfo
                });

                data.fleets.concat(data.detectedFleets).forEach(function (fleet) {
                    startFleet(fleet, fleet.elapsed);
                });
                data.bombardments.forEach(startBombardment);

                return worldMap.setSectors(data.regions).then(function () {
                    worldMap.setFleets(data.fleets);
                    worldMap.setDetectedFleets(data.detectedFleets);
                    worldMap.setBombardments(data.bombardments);
                    // The canvas gets its size in the next animation frame, and a new one on resize
                    requestAnimationFrame(function () {
                        fitView(data.regions);
                    });
                    window.addEventListener('resize', function () {
                        fitView(data.regions);
                    });
                    keepMoving(data);
                });
            })
            .catch(function (error) {
                console.error('Failed to load the demo map:', error);
                container.hidden = true;
            });
    }

    // Load the map data only when the map scrolls into view
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(function (entries) {
            if (entries.some(function (entry) { return entry.isIntersecting; })) {
                observer.disconnect();
                init();
            }
        }, { rootMargin: '200px' });
        observer.observe(container);
    } else {
        init();
    }
})();
