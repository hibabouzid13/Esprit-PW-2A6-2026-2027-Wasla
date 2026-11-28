/* ============================================================
   WASLA — Reconnaissance faciale (connexion + Mon espace)
   ------------------------------------------------------------
   - face-api.js (assets/vendor/face-api, licence MIT) n'est chargé
     qu'au clic, depuis notre serveur (CSP : aucun script externe).
   - Tout le calcul se fait DANS le navigateur : la caméra n'est jamais
     filmée vers le serveur. On n'envoie que le « descripteur » : 128
     nombres qui résument le visage (moyenne de plusieurs images).
   - data-face="login"  : e-mail + visage → ?action=connexion-visage
     data-face="enroll" : visage + mot de passe → ?action=visage-enregistrer
   - Le serveur (VisageController / AuthController::loginVisage) refait
     tous les contrôles et compare les visages.
   ============================================================ */
(function () {
  "use strict";

  const SAMPLES = { login: 3, enroll: 5 };   // images moyennées avant l'envoi
  const MIN_SCORE = 0.6;                     // confiance minimale de la détection
  const MAX_SPREAD = 0.35;                   // images trop différentes = personne qui bouge / change
  let libPromise = null;
  let modelsPromise = null;

  function loadLibrary(src) {
    if (window.faceapi) return Promise.resolve();
    if (!libPromise) {
      libPromise = new Promise((resolve, reject) => {
        const script = document.createElement("script");
        script.src = src;
        script.onload = resolve;
        script.onerror = () => { libPromise = null; reject(new Error("face-api")); };
        document.head.appendChild(script);
      });
    }
    return libPromise;
  }

  function loadModels(base) {
    if (!modelsPromise) {
      const nets = window.faceapi.nets;
      modelsPromise = Promise.all([
        nets.tinyFaceDetector.loadFromUri(base),
        nets.faceLandmark68Net.loadFromUri(base),
        nets.faceRecognitionNet.loadFromUri(base)
      ]).catch((error) => { modelsPromise = null; throw error; });
    }
    return modelsPromise;
  }

  const distance = (a, b) => Math.sqrt(a.reduce((sum, x, i) => sum + (x - b[i]) ** 2, 0));

  function average(samples) {
    return samples[0].map((_, i) => samples.reduce((sum, s) => sum + s[i], 0) / samples.length);
  }

  function setup(root) {
    const mode = root.dataset.face;
    const need = SAMPLES[mode] || 3;
    const $ = (sel) => root.querySelector(sel);
    const startBtn = $("[data-face-start]");
    const panel = $("[data-face-panel]");
    const frame = $("[data-face-frame]");
    const video = $("[data-face-video]");
    const bar = $("[data-face-progress]");
    const statusEl = $("[data-face-status]");
    const saveBtn = $("[data-face-save]");
    const password = $("[data-face-password]");
    const passwordError = $("[data-face-error-password]");
    const emailInput = document.getElementById("login-email");

    let stream = null;
    let running = false;
    let samples = [];
    let descriptor = null;

    function status(text, isError) {
      statusEl.textContent = text;
      statusEl.classList.toggle("is-error", Boolean(isError));
    }

    function progress(ratio) {
      bar.style.width = `${Math.round(Math.min(1, ratio) * 100)}%`;
    }

    function stopCamera() {
      running = false;
      if (stream) stream.getTracks().forEach((track) => track.stop());
      stream = null;
      video.srcObject = null;
      frame.classList.remove("is-detected");
    }

    function fail(text) {
      stopCamera();
      status(text, true);
      startBtn.hidden = false;
      if (saveBtn) saveBtn.disabled = true;
    }

    function reset() {
      stopCamera();
      samples = [];
      descriptor = null;
      progress(0);
      status("");
      if (saveBtn) saveBtn.disabled = true;
      if (passwordError) passwordError.textContent = "";
    }

    async function start() {
      reset();
      if (mode === "login") {
        const email = emailInput ? emailInput.value.trim() : "";
        if (!email) {
          panel.hidden = false;
          frame.hidden = true;            // pas de cadre vide : seulement le message
          bar.parentElement.hidden = true;
          status("Saisissez d'abord votre adresse e-mail, puis cliquez à nouveau.", true);
          if (emailInput) emailInput.focus();
          return;
        }
      }
      panel.hidden = false;
      frame.hidden = false;
      bar.parentElement.hidden = false;
      startBtn.hidden = true;
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        fail("Votre navigateur ne permet pas d'utiliser la caméra (ouvrez le site en localhost ou en HTTPS).");
        return;
      }
      status("Démarrage de la caméra…");
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: "user", width: { ideal: 640 }, height: { ideal: 480 } },
          audio: false
        });
      } catch (error) {
        fail(error && error.name === "NotAllowedError"
          ? "Autorisez l'accès à la caméra pour utiliser la reconnaissance faciale."
          : "Aucune caméra disponible (débranchée ou utilisée par une autre application).");
        return;
      }
      video.srcObject = stream;
      try { await video.play(); } catch (error) { /* lecture automatique déjà gérée par autoplay */ }

      status("Chargement de la reconnaissance faciale…");
      try {
        await loadLibrary(root.dataset.faceapi);
        await loadModels(root.dataset.models);
      } catch (error) {
        fail("Impossible de charger la reconnaissance faciale. Rechargez la page.");
        return;
      }
      if (!stream) return;   // annulé pendant le chargement
      status("Placez votre visage dans l'ovale et regardez la caméra.");
      running = true;
      loop();
    }

    async function loop() {
      if (!running) return;
      let result = null;
      try {
        result = await window.faceapi
          .detectSingleFace(video, new window.faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 }))
          .withFaceLandmarks()
          .withFaceDescriptor();
      } catch (error) {
        result = null;
      }
      if (!running) return;

      if (result && result.detection.score >= MIN_SCORE) {
        frame.classList.add("is-detected");
        samples.push(Array.from(result.descriptor));
        progress(samples.length / need);
        status("Visage détecté, ne bougez pas…");
      } else {
        frame.classList.remove("is-detected");
        status("Aucun visage détecté : placez-vous face à la caméra, dans un endroit éclairé.");
      }

      if (samples.length >= need) {
        const mean = average(samples);
        if (samples.some((s) => distance(s, mean) > MAX_SPREAD)) {
          samples = [];
          progress(0);
          status("Image instable, on recommence : restez immobile.");
        } else {
          descriptor = mean.map((n) => Math.round(n * 1e6) / 1e6);
          stopCamera();
          captured();
          return;
        }
      }
      setTimeout(loop, 250);
    }

    function csrfToken() {
      const field = mode === "login"
        ? document.querySelector('.login-form [name="csrf_token"]')
        : panel.querySelector('[name="csrf_token"]');
      return field ? field.value : "";
    }

    async function send(fields) {
      const data = new FormData();
      data.append("csrf_token", csrfToken());
      Object.entries(fields).forEach(([key, value]) => data.append(key, value));
      try {
        const response = await fetch(root.dataset.action, {
          method: "POST",
          body: data,
          credentials: "same-origin",
          headers: { Accept: "application/json" }
        });
        return await response.json();
      } catch (error) {
        // Réponse non JSON : jeton expiré (redirection), serveur indisponible…
        return { ok: false, errors: { form: "La page a expiré. Rechargez-la puis réessayez." } };
      }
    }

    async function captured() {
      progress(1);
      if (mode === "enroll") {
        status("Visage capturé ✓ Confirmez avec votre mot de passe, puis enregistrez.");
        saveBtn.disabled = false;
        if (password) password.focus();
        return;
      }
      status("Vérification de votre visage…");
      const result = await send({ email: emailInput.value.trim(), descripteur: JSON.stringify(descriptor) });
      if (result.ok && result.redirect) {
        status("Visage reconnu ✓ Connexion…");
        window.location.href = result.redirect;
        return;
      }
      const errors = result.errors || {};
      fail(errors.form || errors.email || "Visage non reconnu. Réessayez ou utilisez votre mot de passe.");
    }

    async function save() {
      if (!descriptor) return;
      passwordError.textContent = "";
      if (!password.value.trim()) {
        passwordError.textContent = "Veuillez saisir votre mot de passe.";
        password.focus();
        return;
      }
      saveBtn.disabled = true;
      status("Enregistrement…");
      const result = await send({ password: password.value, descripteur: JSON.stringify(descriptor) });
      if (result.ok && result.redirect) {
        window.location.href = result.redirect;
        return;
      }
      const errors = result.errors || {};
      if (errors.password) {
        passwordError.textContent = errors.password;
        status("");
        saveBtn.disabled = false;
        password.focus();
      } else {
        fail(errors.form || "Enregistrement impossible. Réessayez.");
      }
    }

    startBtn.addEventListener("click", start);
    $("[data-face-cancel]").addEventListener("click", () => {
      reset();
      panel.hidden = true;
      startBtn.hidden = false;
    });
    if (saveBtn) saveBtn.addEventListener("click", save);
    if (password) {
      password.addEventListener("keydown", (event) => {
        if (event.key === "Enter") { event.preventDefault(); save(); }
      });
    }
    // La caméra s'éteint toujours en quittant la page
    window.addEventListener("pagehide", stopCamera);
  }

  document.querySelectorAll("[data-face]").forEach(setup);
})();
