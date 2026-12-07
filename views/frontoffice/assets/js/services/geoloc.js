/* ============================================================
   WASLA — Module 1 (Houssem) · Carte : géolocalisation
   1. « Me localiser » (bouton de la carte, tout le monde) :
      position du navigateur (API Geolocation) → point bleu + cercle de précision sur la carte SVG,
      gouvernorat trouvé LOCALEMENT avec les contours de tunisia.js, puis sélectionné (panneau de statut).
      Rien n'est envoyé au serveur.
   2. « Utiliser ma position » (modale « Signaler une coupure », citoyen) :
      même position → choix du gouvernorat dans la liste + adresse demandée au serveur
      (route geo-adresse → OpenStreetMap Nominatim). Le citoyen peut corriger avant d'envoyer.
   map.js et pages.js (fichiers communs) ne sont pas modifiés : on utilise window.WASLA_MAP
   et le groupe <g class="map-pan-zoom"> qu'ils créent.
   ============================================================ */
(function () {
  "use strict";

  const GEO = window.WASLA_TUNISIA;
  if (!GEO) return;

  /** Cadre de la Tunisie : mêmes bornes que GeoController::BOUNDS côté serveur. */
  const BOUNDS = { latMin: 30.0, latMax: 37.7, lonMin: 7.4, lonMax: 11.8 };
  const SVG_NS = "http://www.w3.org/2000/svg";

  /* ---------- Position du navigateur ---------- */

  const ERRORS = {
    unsupported: "La géolocalisation n'est pas disponible sur ce navigateur.",
    insecure: "La géolocalisation demande une connexion sécurisée (HTTPS).",
    1: "Localisation refusée : autorisez-la dans votre navigateur, ou choisissez le gouvernorat vous-même.",
    2: "Position indisponible pour le moment.",
    3: "La localisation a pris trop de temps : réessayez.",
    outside: "Votre position semble hors de Tunisie.",
  };

  /** @returns {Promise<{lat:number, lon:number, accuracy:number}>} rejet = message en français */
  function getPosition() {
    return new Promise((resolve, reject) => {
      if (!window.isSecureContext) return reject(ERRORS.insecure);
      if (!navigator.geolocation) return reject(ERRORS.unsupported);
      navigator.geolocation.getCurrentPosition(
        (pos) => {
          const { latitude: lat, longitude: lon, accuracy } = pos.coords;
          if (lat < BOUNDS.latMin || lat > BOUNDS.latMax || lon < BOUNDS.lonMin || lon > BOUNDS.lonMax) {
            reject(ERRORS.outside);
          } else {
            resolve({ lat, lon, accuracy: accuracy || 0 });
          }
        },
        (err) => reject(ERRORS[err.code] || ERRORS[2]),
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 }
      );
    });
  }

  /* ---------- Projection et gouvernorat (données de tunisia.js) ---------- */

  /** Même formule que project() dans map.js. */
  function project(lon, lat) {
    const p = GEO.projection;
    return [p.offsetX + (lon - p.minLon) * p.cosLat * p.scale, p.offsetY + (p.maxLat - lat) * p.scale];
  }

  // Contours des gouvernorats : chemins « M x y L x y … Z » → listes de points
  let rings = null;
  function regionRings() {
    if (rings) return rings;
    rings = (GEO.regions || []).map((region) => ({
      name: region.name,
      polygons: String(region.path)
        .split(/M/i)
        .filter(Boolean)
        .map((sub) => Array.from(sub.matchAll(/(-?\d+(?:\.\d+)?)[ ,](-?\d+(?:\.\d+)?)/g), (m) => [+m[1], +m[2]])),
    }));
    return rings;
  }

  /** Test « point dans polygone » (règle pair-impair, gère les îles). */
  function inside([x, y], polygons) {
    let hit = false;
    polygons.forEach((pts) => {
      for (let i = 0, j = pts.length - 1; i < pts.length; j = i++) {
        const [xi, yi] = pts[i];
        const [xj, yj] = pts[j];
        if (yi > y !== yj > y && x < ((xj - xi) * (y - yi)) / (yj - yi) + xi) hit = !hit;
      }
    });
    return hit;
  }

  /** Nom du gouvernorat (tel qu'écrit sur la carte) qui contient la position, ou null (mer, frontière). */
  function findRegion(lon, lat) {
    const point = project(lon, lat);
    const found = regionRings().find((region) => inside(point, region.polygons));
    return found ? found.name : null;
  }

  /** « Le Kef » / « El Kef », « La Manouba » / « Manouba », accents… → même clé. */
  function key(name) {
    return String(name || "")
      .normalize("NFD")
      .replace(/[̀-ͯ]/g, "")
      .toLowerCase()
      .replace(/^(gouvernorat\s+(de\s+|d')?)/, "")
      .replace(/^(le|la|el|l')\s*/, "")
      .replace(/[^a-z]/g, "");
  }

  /* ---------- Point bleu sur la carte ---------- */

  function svgEl(tag, attrs) {
    const node = document.createElementNS(SVG_NS, tag);
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, String(v)));
    return node;
  }

  function drawMarker(pos) {
    const group = document.querySelector("[data-map-canvas] .map-pan-zoom");
    if (!group) return false;
    const old = group.querySelector("[data-geo-marker]");
    if (old) old.remove();

    const [x, y] = project(pos.lon, pos.lat);
    // Précision en mètres → unités de la carte (1° de latitude ≈ 111,32 km)
    const radius = Math.min(60, Math.max(4.5, (pos.accuracy / 111320) * GEO.projection.scale));
    const marker = svgEl("g", { "data-geo-marker": "", "pointer-events": "none" });
    const title = svgEl("title", {});
    title.textContent = "Votre position";
    marker.appendChild(title);
    marker.appendChild(svgEl("circle", { cx: x, cy: y, r: radius, fill: "#1a73e8", "fill-opacity": 0.15, stroke: "#1a73e8", "stroke-opacity": 0.4, "stroke-width": 0.6 }));
    const pulse = svgEl("circle", { cx: x, cy: y, r: 4.5, fill: "none", stroke: "#1a73e8", "stroke-width": 1.2 });
    if (!window.matchMedia || !window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      pulse.appendChild(svgEl("animate", { attributeName: "r", from: 4.5, to: 12, dur: "1.6s", repeatCount: "indefinite" }));
      pulse.appendChild(svgEl("animate", { attributeName: "stroke-opacity", from: 0.8, to: 0, dur: "1.6s", repeatCount: "indefinite" }));
    }
    marker.appendChild(pulse);
    marker.appendChild(svgEl("circle", { cx: x, cy: y, r: 4.5, fill: "#1a73e8", stroke: "#fff", "stroke-width": 1.6 }));
    group.appendChild(marker);
    return true;
  }

  function precision(accuracy) {
    if (!accuracy) return "";
    return accuracy >= 1000 ? ` (± ${(accuracy / 1000).toFixed(1).replace(".", ",")} km)` : ` (± ${Math.round(accuracy)} m)`;
  }

  function setBusy(button, busy) {
    button.disabled = busy;
    button.setAttribute("aria-busy", busy ? "true" : "false");
  }

  /* ---------- 1. « Me localiser » sur la carte ---------- */

  const status = document.querySelector("[data-geo-status]");
  let statusTimer = null;
  function showStatus(text) {
    if (!status) return;
    status.textContent = text;
    status.hidden = false;
    status.style.display = "";
    clearTimeout(statusTimer);
    statusTimer = setTimeout(() => {
      status.hidden = true;
      status.style.display = "none";
    }, 6000);
  }

  function locateOnMap(pos) {
    drawMarker(pos);
    const region = findRegion(pos.lon, pos.lat);
    if (region && window.WASLA_MAP && typeof window.WASLA_MAP.selectZone === "function") {
      window.WASLA_MAP.selectZone(region);
    }
    return region;
  }

  document.querySelectorAll("[data-geo-locate]").forEach((button) => {
    button.addEventListener("click", () => {
      setBusy(button, true);
      showStatus("Localisation en cours…");
      getPosition()
        .then((pos) => {
          const region = locateOnMap(pos);
          showStatus(region ? `Vous êtes ici : ${region}${precision(pos.accuracy)}` : `Position affichée${precision(pos.accuracy)}`);
        })
        .catch((message) => showStatus(message))
        .finally(() => setBusy(button, false));
    });
  });

  /* ---------- 2. « Utiliser ma position » dans la modale ---------- */

  const fill = document.querySelector("[data-geo-fill]");
  const form = document.querySelector("[data-report-form]");
  if (!fill || !form) return;

  const fillStatus = document.querySelector("[data-geo-fill-status]");
  const credit = document.querySelector("[data-geo-credit]");
  const zone = form.querySelector("#report-zone");
  const address = form.querySelector("#report-address");

  function say(text) {
    if (fillStatus) fillStatus.textContent = text;
  }

  /** Choisit l'option du gouvernorat ; renvoie true si trouvée. */
  function selectGouvernorat(...names) {
    if (!zone) return false;
    const wanted = names.filter(Boolean).map(key);
    const option = Array.from(zone.options).find((o) => o.value && wanted.includes(key(o.textContent)));
    if (!option) return false;
    zone.value = option.value;
    zone.dispatchEvent(new Event("change", { bubbles: true }));
    return true;
  }

  async function askAddress(pos) {
    const body = new FormData();
    const token = form.querySelector('input[name="csrf_token"]');
    body.append("csrf_token", token ? token.value : "");
    body.append("lat", pos.lat.toFixed(6));
    body.append("lon", pos.lon.toFixed(6));
    const response = await fetch(fill.dataset.geoUrl, {
      method: "POST",
      body,
      credentials: "same-origin",
      headers: { Accept: "application/json" },
      redirect: "manual",   // jeton expiré ou session perdue → redirection : on la traite comme une erreur
    });
    const isJson = (response.headers.get("Content-Type") || "").includes("application/json");
    const data = isJson ? await response.json() : null;
    if (!response.ok || !data || !data.ok) {
      throw (data && data.error) || "Adresse indisponible : saisissez-la à la main.";
    }
    return data;
  }

  fill.addEventListener("click", async () => {
    setBusy(fill, true);
    say("Localisation en cours…");
    try {
      const pos = await getPosition();
      const region = locateOnMap(pos);
      const zoneOk = selectGouvernorat(region);
      say("Recherche de l'adresse…");
      try {
        const data = await askAddress(pos);
        if (!zoneOk) selectGouvernorat(data.gouvernorat);
        if (address && data.address) {
          address.value = data.address;
          address.dispatchEvent(new Event("input", { bubbles: true }));
          if (credit) credit.hidden = false;
        }
        say(`Position trouvée${precision(pos.accuracy)} : vérifiez l'adresse.`);
      } catch (error) {
        // Panne réseau (TypeError de fetch) → message générique, jamais le texte technique
        const message = typeof error === "string" ? error : "Adresse indisponible : saisissez-la à la main.";
        say(zoneOk ? `Gouvernorat choisi. ${message}` : message);
      }
    } catch (error) {
      say(typeof error === "string" ? error : ERRORS[2]);
    } finally {
      setBusy(fill, false);
    }
  });
})();
