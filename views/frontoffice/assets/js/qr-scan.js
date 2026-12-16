/**
 * qr-scan.js — « Connecter un nouvel appareil », côté appareil DÉJÀ connecté (page appareils).
 *
 * 1. Lecture : caméra (getUserMedia + jsQR, bibliothèque locale Apache 2.0) ou code court saisi.
 * 2. POST qr-scan : le serveur vérifie la demande et renvoie les infos du nouvel appareil.
 * 3. Décision EXPLICITE : POST qr-confirmer ou qr-refuser. Rien ne se passe sans ce clic.
 *
 * La caméra n'est disponible que sur une page sécurisée (HTTPS ou localhost) : sinon, le code court reste possible.
 */
(function () {
  "use strict";

  const root = document.querySelector("[data-qr-scan]");
  if (!root) return;

  const $ = (sel) => root.querySelector(sel);
  const steps = {
    scan: $('[data-step="scan"]'),
    confirm: $('[data-step="confirm"]'),
    result: $('[data-step="result"]')
  };
  const els = {
    camera: $("[data-camera]"),
    video: $("[data-video]"),
    status: $("[data-scan-status]"),
    start: $("[data-camera-start]"),
    stop: $("[data-camera-stop]"),
    form: $("[data-code-form]"),
    codeInput: $("#qr-code-input"),
    codeError: $("[data-code-error]"),
    confirmTimer: $("[data-confirm-timer]"),
    resultTitle: $("[data-result-title]"),
    resultText: $("[data-result-text]")
  };

  const PREFIX = "WASLA-QR:";
  let stream = null;
  let frameRequest = 0;
  let requestId = 0;
  let sending = false;
  let confirmDeadline = 0;
  let confirmTimer = null;
  const canvas = document.createElement("canvas");
  const context = canvas.getContext("2d", { willReadFrequently: true });

  function setStatus(text, kind) {
    els.status.className = "qr-state qr-state--" + (kind || "waiting");
    els.status.textContent = text;
  }

  function showStep(name) {
    Object.entries(steps).forEach(([key, el]) => { el.hidden = key !== name; });
    const heading = steps[name].querySelector("h2");
    if (heading) { heading.setAttribute("tabindex", "-1"); heading.focus({ preventScroll: false }); }
  }

  async function post(url, fields) {
    const body = new FormData();
    body.set("csrf_token", root.dataset.csrf);
    Object.entries(fields).forEach(([k, v]) => body.set(k, v));
    try {
      const response = await fetch(url, { method: "POST", body, credentials: "same-origin", headers: { Accept: "application/json" } });
      const data = await response.json().catch(() => null);
      if (data && data.login) {
        setTimeout(() => { window.location.href = data.login; }, 1500);
      }
      return data || { ok: false, message: "Réponse inattendue du serveur. Rechargez la page." };
    } catch (error) {
      return { ok: false, message: "Connexion au serveur impossible. Vérifiez votre réseau." };
    }
  }

  // ---------------- CAMÉRA ----------------

  function cameraSupported() {
    return window.isSecureContext && navigator.mediaDevices && typeof navigator.mediaDevices.getUserMedia === "function";
  }

  /** Taille demandée : assez de détails pour lire un QR Code affiché à 30-50 cm. */
  const VIDEO_SIZE = { width: { ideal: 1280 }, height: { ideal: 720 } };

  /** Message clair pour chaque erreur de getUserMedia(). */
  function cameraErrorMessage(error) {
    switch (error && error.name) {
      case "NotAllowedError":
      case "SecurityError":
        return "Accès à la caméra refusé. Touchez l'icône à gauche de l'adresse → Autorisations → Caméra → Autoriser, puis réessayez. Vous pouvez aussi saisir le code.";
      case "NotReadableError":
      case "TrackStartError":
        return "La caméra est déjà utilisée par une autre application. Fermez-la, puis réessayez, ou saisissez le code.";
      case "NotFoundError":
      case "DevicesNotFoundError":
      case "OverconstrainedError":
        return "Aucune caméra utilisable n'a été trouvée sur cet appareil. Saisissez le code affiché sous le QR Code.";
      case "AbortError":
        return "La caméra a été interrompue. Réessayez, ou saisissez le code.";
      default:
        return "Impossible d'ouvrir la caméra. Saisissez le code affiché sous le QR Code.";
    }
  }

  /** Ouvre la caméra arrière si possible ; sinon n'importe quelle caméra (ordinateur, tablette sans caméra arrière). */
  async function openStream() {
    try {
      return await navigator.mediaDevices.getUserMedia({ video: Object.assign({ facingMode: { ideal: "environment" } }, VIDEO_SIZE), audio: false });
    } catch (error) {
      if (error && (error.name === "OverconstrainedError" || error.name === "NotFoundError")) {
        return navigator.mediaDevices.getUserMedia({ video: true, audio: false });
      }
      throw error;
    }
  }

  /**
   * Certains téléphones Android ignorent facingMode et ouvrent la caméra avant.
   * Une fois l'autorisation donnée, les noms des caméras sont connus : on bascule sur la caméra arrière.
   */
  async function preferBackCamera(current) {
    const track = current.getVideoTracks()[0];
    const settings = track && track.getSettings ? track.getSettings() : {};
    if (settings.facingMode === "environment" || typeof navigator.mediaDevices.enumerateDevices !== "function") {
      return current;
    }
    const devices = await navigator.mediaDevices.enumerateDevices().catch(() => []);
    const back = devices.find((d) => d.kind === "videoinput" && /back|rear|arri[eè]re|environment|tr[aá]s/i.test(d.label));
    if (!back || back.deviceId === settings.deviceId) {
      return current;
    }
    try {
      const other = await navigator.mediaDevices.getUserMedia({ video: Object.assign({ deviceId: { exact: back.deviceId } }, VIDEO_SIZE), audio: false });
      current.getTracks().forEach((t) => t.stop());
      return other;
    } catch (error) {
      return current;   // on garde la caméra déjà ouverte
    }
  }

  /** Page ouverte en HTTP depuis une adresse réseau : la caméra est bloquée par le navigateur. */
  function showInsecureContext() {
    els.status.className = "qr-state qr-state--refused";
    els.status.textContent = "Caméra bloquée : cette page n'est pas sécurisée (HTTP). Ouvrez-la en HTTPS : ";
    const link = document.createElement("a");
    link.href = window.location.href.replace(/^http:/, "https:");
    link.textContent = link.href.replace(/^https:\/\/([^/]+).*$/, "https://$1/…");
    els.status.appendChild(link);
    els.status.appendChild(document.createTextNode(" — ou saisissez le code affiché sous le QR Code."));
    els.start.disabled = true;
    els.start.setAttribute("aria-disabled", "true");
  }

  async function startCamera() {
    if (!cameraSupported()) {
      if (!window.isSecureContext) {
        showInsecureContext();
      } else {
        setStatus("La caméra n'est disponible que sur une page sécurisée (HTTPS ou localhost). Saisissez le code affiché sous le QR Code.", "refused");
      }
      els.codeInput.focus();
      return;
    }
    els.start.disabled = true;
    setStatus("Ouverture de la caméra… Autorisez l'accès si le navigateur le demande.", "waiting");
    try {
      stream = await openStream();
      stream = await preferBackCamera(stream);
    } catch (error) {
      els.start.disabled = false;
      setStatus(cameraErrorMessage(error), "refused");
      return;
    }
    els.start.disabled = false;
    els.video.srcObject = stream;
    // play() n'est pas attendu : l'aperçu s'affiche tout de suite, readFrame() attend que la vidéo ait des images
    els.video.play().catch(() => {});
    els.camera.hidden = false;
    els.start.hidden = true;
    els.stop.hidden = false;
    setStatus("Visez le QR Code affiché sur le nouvel appareil…", "waiting");
    frameRequest = requestAnimationFrame(readFrame);
  }

  function stopCamera() {
    cancelAnimationFrame(frameRequest);
    if (stream) stream.getTracks().forEach((track) => track.stop());
    stream = null;
    els.video.srcObject = null;
    els.camera.hidden = true;
    els.start.hidden = false;
    els.stop.hidden = true;
  }

  function readFrame() {
    if (!stream) return;
    const video = els.video;
    if (video.readyState === video.HAVE_ENOUGH_DATA && typeof window.jsQR === "function") {
      // Image réduite à 720 px de large au plus : assez de détails pour un QR Code lointain, lecture rapide sur téléphone
      const scale = Math.min(1, 720 / video.videoWidth);
      canvas.width = Math.round(video.videoWidth * scale);
      canvas.height = Math.round(video.videoHeight * scale);
      context.drawImage(video, 0, 0, canvas.width, canvas.height);
      const image = context.getImageData(0, 0, canvas.width, canvas.height);
      const found = window.jsQR(image.data, image.width, image.height, { inversionAttempts: "dontInvert" });
      if (found && found.data) {
        if (found.data.indexOf(PREFIX) === 0) {
          stopCamera();
          submit({ qr: found.data });
          return;
        }
        setStatus("Ce QR Code n'est pas un QR Code de connexion WASLA.", "refused");
      }
    }
    frameRequest = requestAnimationFrame(readFrame);
  }

  // ---------------- ENVOI DU SCAN ----------------

  async function submit(fields) {
    if (sending) return;
    sending = true;
    setStatus("Vérification du QR Code…", "waiting");
    const data = await post(root.dataset.scanUrl, fields);
    sending = false;
    if (!data.ok) {
      setStatus(data.message, "refused");
      if (fields.code !== undefined) {
        els.codeError.textContent = data.message;
        els.codeError.classList.add("is-visible");
        els.codeInput.classList.add("is-invalid");
      }
      return;
    }
    requestId = data.id;
    Object.entries(data.appareil).forEach(([key, value]) => {
      const dd = steps.confirm.querySelector('[data-device="' + key + '"]');
      if (dd) dd.textContent = value;
    });
    confirmDeadline = Date.now() + data.expires_in * 1000;
    tickConfirm();
    confirmTimer = setInterval(tickConfirm, 1000);
    showStep("confirm");
  }

  function tickConfirm() {
    const left = Math.max(0, Math.ceil((confirmDeadline - Date.now()) / 1000));
    els.confirmTimer.textContent = left > 0 ? "Vous avez " + left + " s pour décider." : "Délai dépassé.";
    if (left === 0) clearInterval(confirmTimer);
  }

  els.form.addEventListener("submit", (event) => {
    event.preventDefault();
    const code = els.codeInput.value.replace(/[\s-]/g, "").toUpperCase();
    els.codeError.classList.remove("is-visible");
    els.codeInput.classList.remove("is-invalid");
    if (!/^[A-Z0-9]{8}$/.test(code)) {
      els.codeError.textContent = "Le code contient 8 caractères (lettres et chiffres), par exemple ABCD-EFGH.";
      els.codeError.classList.add("is-visible");
      els.codeInput.classList.add("is-invalid");
      els.codeInput.focus();
      return;
    }
    stopCamera();
    submit({ code });
  });

  // ---------------- DÉCISION EXPLICITE ----------------

  root.querySelectorAll("[data-decide]").forEach((button) => {
    button.addEventListener("click", async () => {
      const confirm = button.dataset.decide === "confirm";
      root.querySelectorAll("[data-decide]").forEach((b) => { b.disabled = true; });
      const data = await post(confirm ? root.dataset.confirmUrl : root.dataset.refuseUrl, { id: String(requestId) });
      root.querySelectorAll("[data-decide]").forEach((b) => { b.disabled = false; });
      clearInterval(confirmTimer);
      els.resultTitle.textContent = data.ok ? (confirm ? "Connexion autorisée" : "Demande refusée") : "Action impossible";
      els.resultText.className = "qr-state qr-state--" + (data.ok && confirm ? "success" : "refused");
      els.resultText.textContent = data.message;
      showStep("result");
    });
  });

  $("[data-restart]").addEventListener("click", () => {
    requestId = 0;
    els.codeInput.value = "";
    setStatus("Activez la caméra puis visez le QR Code affiché sur le nouvel appareil.", "waiting");
    showStep("scan");
  });

  els.start.addEventListener("click", startCamera);
  els.stop.addEventListener("click", () => {
    stopCamera();
    setStatus("Caméra arrêtée.", "waiting");
  });
  window.addEventListener("pagehide", stopCamera);
  // Onglet en arrière-plan (autre application, écran verrouillé) : la caméra est libérée
  document.addEventListener("visibilitychange", () => {
    if (document.hidden && stream) {
      stopCamera();
      setStatus("Caméra arrêtée pendant que la page était cachée. Touchez « Activer la caméra » pour reprendre.", "waiting");
    }
  });

  if (!cameraSupported()) {
    if (!window.isSecureContext) {
      showInsecureContext();
    } else {
      setStatus("Caméra indisponible sur cette page (HTTPS ou localhost requis) : saisissez le code affiché sous le QR Code.", "waiting");
    }
  }
})();
