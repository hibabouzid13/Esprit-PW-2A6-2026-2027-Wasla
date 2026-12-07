/* ============================================================
   WASLA — Module 1 (Houssem) · Carte : « Historique de mes signalements »
   La modale « Signaler une coupure » sert aussi à MODIFIER un signalement :
     - bouton [data-edit-report] (ligne de l'historique) → mode « modifier »,
       champs pré-remplis depuis ses data-* et formulaire envoyé à signalement-modifier ;
     - autres boutons [data-open-report] → mode « signaler » (formulaire vide, envoyé à signaler).
   L'ouverture / fermeture reste gérée par pages.js (fichier commun, non modifié).
   Le contrôle de saisie reste celui de validation.js, revérifié en PHP (SignalementController::check).
   ============================================================ */
(function () {
  "use strict";

  const modal = document.querySelector("[data-report-modal]");
  if (!modal) return;   // visiteur ou rôle non citoyen : pas de modale

  const form = modal.querySelector("[data-report-form]");
  const idInput = modal.querySelector("[data-report-id]");
  const title = modal.querySelector("[data-report-title]");
  const subtitle = modal.querySelector("[data-report-subtitle]");
  const submit = modal.querySelector("[data-report-submit]");
  const zone = modal.querySelector("#report-zone");
  const type = modal.querySelector("#report-type");
  const address = modal.querySelector("#report-address");
  const message = modal.querySelector("#report-message");
  if (!form || !idInput || !zone || !type || !address || !message) return;

  const TEXTS = {
    create: {
      title: "Signaler une coupure",
      subtitle: "Votre signalement sera visible par la communauté.",
      submit: "Envoyer le signalement",
    },
    edit: {
      title: "Modifier mon signalement",
      subtitle: "Modifiable tant que STEG / SONEDE ne l'a pas traité.",
      submit: "Enregistrer",
    },
  };

  // La liste des gouvernorats vient du serveur (valeur = id_zone). Si une version de pages.js
  // la remplace par des noms, on remet celle du serveur au chargement.
  const serverZones = zone.innerHTML;
  document.addEventListener("DOMContentLoaded", () => {
    if (zone.innerHTML !== serverZones) {
      const selected = zone.value;
      zone.innerHTML = serverZones;
      if (selected) zone.value = selected;
    }
  });

  /** Efface les erreurs affichées (validation.js ou serveur) avant de changer de mode. */
  function clearErrors() {
    form.querySelectorAll(".is-invalid").forEach((field) => field.classList.remove("is-invalid"));
    form.querySelectorAll(".field__error").forEach((out) => {
      out.textContent = "";
      out.classList.remove("is-visible");
    });
  }

  function setMode(mode, values) {
    const edit = mode === "edit";
    const t = TEXTS[mode];
    form.action = edit ? modal.dataset.editAction : modal.dataset.createAction;
    idInput.disabled = !edit;          // l'id n'est envoyé qu'en modification
    idInput.value = edit ? values.id : "";
    if (title) title.textContent = t.title;
    if (subtitle) subtitle.textContent = t.subtitle;
    if (submit) submit.textContent = t.submit;
    form.dataset.mode = mode;

    if (values) {
      zone.value = values.zone || "";
      type.value = values.type || "electricite";
      address.value = values.address || "";
      message.value = values.message || "";
    }
    clearErrors();
    // Message et mention OpenStreetMap de « Utiliser ma position » (geoloc.js) : remis à zéro
    const geoStatus = modal.querySelector("[data-geo-fill-status]");
    const geoCredit = modal.querySelector("[data-geo-credit]");
    if (geoStatus) geoStatus.textContent = "";
    if (geoCredit) geoCredit.hidden = true;
  }

  // Mode de départ : « modifier » si le serveur a rouvert la modale après une erreur de modification
  form.dataset.mode = idInput.disabled ? "create" : "edit";

  document.querySelectorAll("[data-open-report]").forEach((button) => {
    button.addEventListener("click", () => {
      if (button.hasAttribute("data-edit-report")) {
        const d = button.dataset;
        setMode("edit", { id: d.id, zone: d.zone, type: d.type, address: d.address, message: d.message });
      } else if (form.dataset.mode === "edit") {
        // Retour au mode « signaler » : formulaire vidé (la saisie d'une modification n'a rien à y faire)
        setMode("create", { zone: "", type: "electricite", address: "", message: "" });
      }
    });
  });
})();
