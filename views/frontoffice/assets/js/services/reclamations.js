/*
 * services/reclamations.js — Module 2 (Hiba) : formulaire « Contester une facture ».
 * Complète validation.js (fichier commun, non modifié) avec deux comportements propres au formulaire :
 *
 *   - compteur de caractères :   <textarea data-count-max="1000" id="x">  +  <span data-count-for="x">
 *   - montant contesté ≤ montant de la facture choisie :
 *       <input data-montant-max="145.200" data-max-template="… ({max} TND).">
 *       La limite suit la facture choisie dans la liste (<option data-montant="…">).
 *
 * Les mêmes contrôles sont refaits en PHP (ReclamationController), avec les mêmes messages.
 * Chargé AVANT validation.js : on s'installe après lui (setTimeout) pour que nos écouteurs passent après les siens.
 */
(function () {
  "use strict";

  const toNumber = (text) => Number(String(text).trim().replace(",", "."));
  const format = (n) => n.toLocaleString("fr-FR", { minimumFractionDigits: 3, maximumFractionDigits: 3 }).replace(/ /g, " ");

  function setupCounters(form) {
    form.querySelectorAll("textarea[data-count-max]").forEach((area) => {
      const out = form.querySelector(`[data-count-for="${area.id}"]`);
      if (!out) return;
      const update = () => { out.textContent = String(area.value.trim().length); };
      area.addEventListener("input", update);
      update();
    });
  }

  function setupMontant(form) {
    const field = form.querySelector("[data-montant-max]");
    if (!field) return;
    const select = form.querySelector('select[name="id_facture"]');
    const hint = form.querySelector("[data-montant-hint]");

    /** Erreur du montant, ou "" (champ vide ou au format faux : géré par validation.js). */
    function check() {
      const max = field.dataset.montantMax;
      const value = field.value.trim();
      if (value === "" || max === "" || !/^\d+([.,]\d{1,3})?$/.test(value)) return "";
      return toNumber(value) > Number(max) ? field.dataset.maxTemplate.replace("{max}", format(Number(max))) : "";
    }

    function show(message) {
      if (window.WASLA_validate) window.WASLA_validate.show(form, field, message);
    }

    /** validation.js a déjà une erreur sur ce champ (format) : on la laisse affichée. */
    const baseError = () => (window.WASLA_validate ? window.WASLA_validate.check(form, field) !== "" : false);

    if (select) {
      select.addEventListener("change", () => {
        const option = select.selectedOptions[0];
        const montant = option ? option.dataset.montant || "" : "";
        field.dataset.montantMax = montant;
        if (hint) {
          hint.textContent = "La partie de la facture que vous jugez incorrecte" + (montant ? ` (au plus ${format(Number(montant))} TND).` : ".");
        }
        if (!baseError()) show(check());
      });
    }
    field.addEventListener("blur", () => { if (!baseError()) show(check()); });

    form.addEventListener("submit", (event) => {
      if (event.defaultPrevented || baseError()) return;   // validation.js a déjà bloqué l'envoi
      const message = check();
      if (!message) return;
      event.preventDefault();
      show(message);
      field.focus();
      // validation.js a désactivé le bouton (« Envoi… ») en croyant le formulaire valide : on le rétablit
      const submit = form.querySelector('[type="submit"]');
      if (submit && submit.disabled) {
        submit.disabled = false;
        submit.innerHTML = submit.dataset.label || submit.innerHTML;
      }
      if (window.WASLA_toast) window.WASLA_toast("Veuillez corriger les champs indiqués.");
    });
  }

  document.addEventListener("DOMContentLoaded", () => {
    setTimeout(() => {
      document.querySelectorAll("form[data-reclamation-form]").forEach((form) => {
        const submit = form.querySelector('[type="submit"]');
        if (submit) submit.dataset.label = submit.innerHTML;   // contenu d'origine (icône + texte)
        setupCounters(form);
        setupMontant(form);
      });
    }, 0);
  });
})();
