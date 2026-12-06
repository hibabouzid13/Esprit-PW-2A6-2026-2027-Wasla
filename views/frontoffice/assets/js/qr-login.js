/**
 * qr-login.js — « Se connecter avec QR Code », côté NOUVEL appareil (page qr-connexion).
 *
 * 1. POST qr-init  : le serveur crée une demande temporaire et renvoie le contenu du QR + un code court.
 * 2. Le QR est dessiné en SVG par qrcode.js (bibliothèque locale, licence MIT).
 * 3. GET qr-statut toutes les 2 s : en attente → scanné → connexion confirmée (redirection) / refusé / expiré.
 * 4. QR expiré : un nouveau est créé automatiquement (5 fois au plus), puis un bouton le propose.
 *
 * Aucune donnée sensible ici : le QR ne contient qu'un jeton aléatoire, et c'est le serveur qui ouvre
 * la session, uniquement pour CE navigateur et seulement après confirmation sur l'appareil connecté.
 */
(function () {
  "use strict";

  const root = document.querySelector("[data-qr-login]");
  if (!root || typeof window.qrcode !== "function") return;

  const els = {
    image: root.querySelector("[data-qr-image]"),
    overlay: root.querySelector("[data-qr-overlay]"),
    renew: root.querySelector("[data-qr-renew]"),
    status: root.querySelector("[data-qr-status]"),
    timer: root.querySelector("[data-qr-timer]"),
    code: root.querySelector("[data-qr-code]")
  };

  const POLL_MS = 2000;
  const MAX_AUTO_RENEW = 5;

  const STATES = {
    loading:  { cls: "waiting", text: "Génération du QR Code…" },
    waiting:  { cls: "waiting", text: "En attente de scan" },
    scanned:  { cls: "scanned", text: "QR Code scanné — confirmez la connexion sur votre autre appareil" },
    success:  { cls: "success", text: "Connexion confirmée — redirection…" },
    expired:  { cls: "expired", text: "QR Code expiré" },
    refused:  { cls: "refused", text: "Connexion refusée sur l'autre appareil" },
    error:    { cls: "refused", text: "Erreur" }
  };

  let deadline = 0;          // fin de validité du QR (ms)
  let pollTimer = null;
  let tickTimer = null;
  let autoRenews = 0;
  let busy = false;

  function setState(name, message) {
    const s = STATES[name];
    els.status.className = "qr-state qr-state--" + s.cls;
    els.status.textContent = message || s.text;
    root.dataset.state = name;
  }

  function stopTimers() {
    clearInterval(pollTimer);
    clearInterval(tickTimer);
    pollTimer = tickTimer = null;
  }

  function showOverlay(show) {
    els.overlay.hidden = !show;
    root.classList.toggle("is-dimmed", show);
  }

  function tick() {
    const left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
    els.timer.textContent = left > 0 ? "Expire dans " + left + " s" : "";
  }

  async function request(url, options) {
    const response = await fetch(url, Object.assign({ credentials: "same-origin", headers: { Accept: "application/json" } }, options));
    return response.json();
  }

  function drawQr(payload) {
    const qr = window.qrcode(0, "M");
    qr.addData(payload);
    qr.make();
    els.image.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true, alt: "QR Code de connexion WASLA" });
    els.image.setAttribute("aria-label", "QR Code de connexion WASLA");
  }

  async function createQr() {
    if (busy) return;
    busy = true;
    stopTimers();
    showOverlay(false);
    setState("loading");
    els.timer.textContent = "";
    try {
      const body = new FormData();
      body.set("csrf_token", root.dataset.csrf);
      const data = await request(root.dataset.initUrl, { method: "POST", body });
      if (!data || !data.ok) {
        setState("error", (data && data.message) || "Impossible de créer le QR Code.");
        els.image.innerHTML = "";
        showOverlay(true);
        return;
      }
      drawQr(data.payload);
      els.code.textContent = data.code;
      deadline = Date.now() + data.expires_in * 1000;
      setState("waiting");
      tick();
      tickTimer = setInterval(tick, 1000);
      pollTimer = setInterval(poll, POLL_MS);
    } catch (error) {
      setState("error", "Connexion au serveur impossible. Vérifiez votre réseau puis réessayez.");
      showOverlay(true);
    } finally {
      busy = false;
    }
  }

  async function poll() {
    let data;
    try {
      data = await request(root.dataset.statusUrl);
    } catch (error) {
      return; // coupure réseau passagère : on réessaie au prochain intervalle
    }
    if (!data) return;

    switch (data.statut) {
      case "en_attente":
        deadline = Date.now() + data.expires_in * 1000;
        if (root.dataset.state !== "waiting") setState("waiting");
        break;
      case "scanne":
        deadline = Date.now() + data.expires_in * 1000;
        if (root.dataset.state !== "scanned") setState("scanned");
        showOverlay(false);
        root.classList.add("is-scanned");
        break;
      case "connecte":
      case "deja_connecte":
        stopTimers();
        setState("success");
        els.timer.textContent = "";
        window.location.href = data.redirect;
        break;
      case "refuse":
        stopTimers();
        root.classList.remove("is-scanned");
        setState("refused");
        els.timer.textContent = "";
        showOverlay(true);
        break;
      case "expire":
      case "aucun":
        stopTimers();
        root.classList.remove("is-scanned");
        if (autoRenews < MAX_AUTO_RENEW) {
          autoRenews += 1;
          createQr();
        } else {
          setState("expired");
          els.timer.textContent = "";
          showOverlay(true);
        }
        break;
      default:
        break;
    }
  }

  els.renew.addEventListener("click", () => {
    autoRenews = 0;
    createQr();
  });

  // Onglet en arrière-plan puis revenu : on vérifie l'état tout de suite
  document.addEventListener("visibilitychange", () => {
    if (!document.hidden && pollTimer) poll();
  });

  createQr();
})();
