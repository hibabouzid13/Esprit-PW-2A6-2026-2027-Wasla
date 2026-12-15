/* =====================================================================
   WASLA — Module 2 (Hiba) : « Remplir depuis une photo » (Gemini Vision)
   ---------------------------------------------------------------------
   Sur le formulaire d'ajout d'une facture (page et fenêtre de Factures & IA) :
   1. le citoyen choisit une photo (aperçu local, rien n'est envoyé) ;
   2. « Lire la facture » l'envoie au serveur (fetch, jeton CSRF) → route facture-lire-photo ;
   3. le serveur la fait lire par Gemini et revérifie chaque valeur avec les règles du formulaire ;
   4. les champs lus sont remplis et surlignés « à vérifier ». RIEN n'est enregistré :
      le citoyen vérifie, corrige puis valide le formulaire comme d'habitude.
   Aucune donnée n'est insérée avec innerHTML : valeurs et messages passent par value / textContent.
   ===================================================================== */
(function () {
  "use strict";

  const TAILLE_MAX = 5 * 1024 * 1024;
  const TYPES = ["image/jpeg", "image/png", "image/webp"];
  const CHAMPS = ["reference_abonnement", "reference_paiement", "periode_debut", "periode_fin", "quantite", "montant", "date_echeance"];
  const MESSAGE_DEFAUT = "JPG, PNG ou WebP · 5 Mo au maximum · la photo n'est pas conservée.";

  function setup(bloc) {
    const form = bloc.closest("form");
    const input = bloc.querySelector("[data-photo-input]");
    const apercu = bloc.querySelector("[data-photo-preview]");
    const bouton = bloc.querySelector("[data-photo-read]");
    const statut = bloc.querySelector("[data-photo-status]");
    const libelle = bloc.querySelector("[data-photo-pick-label]");
    if (!form || !input || !bouton) return;
    let photo = null;

    // Le surlignage « à vérifier » disparaît dès que le citoyen modifie lui-même le champ
    const oublier = (ev) => {
      if (!ev.isTrusted || !ev.target.name) return;
      if (ev.target.name === "type_ressource") {
        form.querySelectorAll(".bill-option.is-from-photo").forEach((el) => el.classList.remove("is-from-photo"));
      } else {
        ev.target.classList.remove("is-from-photo");
      }
    };
    form.addEventListener("input", oublier);
    form.addEventListener("change", oublier);

    const dire = (message, type) => {
      statut.textContent = message;
      statut.classList.toggle("is-error", type === "error");
      statut.classList.toggle("is-ok", type === "ok");
    };

    input.addEventListener("change", () => {
      photo = null;
      bouton.disabled = true;
      apercu.hidden = true;
      const fichier = input.files && input.files[0];
      if (!fichier) {
        dire(MESSAGE_DEFAUT);
        return;
      }
      if (!TYPES.includes(fichier.type)) {
        dire("Ce fichier n'est pas une photo JPG, PNG ou WebP.", "error");
        return;
      }
      if (fichier.size > TAILLE_MAX) {
        dire("Photo trop lourde (5 Mo au maximum).", "error");
        return;
      }
      photo = fichier;
      // Aperçu en data: (autorisé par la CSP), lu localement dans le navigateur
      const lecteur = new FileReader();
      lecteur.onload = () => {
        apercu.src = String(lecteur.result);
        apercu.hidden = false;
      };
      lecteur.readAsDataURL(fichier);
      libelle.textContent = "Changer de photo";
      bouton.disabled = false;
      dire("Photo prête : cliquez sur « Lire la facture ».");
    });

    bouton.addEventListener("click", async () => {
      if (!photo) return;
      const jeton = form.querySelector('[name="csrf_token"]');
      const donnees = new FormData();
      donnees.append("csrf_token", jeton ? jeton.value : "");
      donnees.append("photo", photo);
      bouton.disabled = true;
      bloc.classList.add("is-loading");
      dire("Lecture de la facture en cours… (quelques secondes)");
      try {
        const rep = await fetch(bloc.dataset.action, { method: "POST", body: donnees, credentials: "same-origin" });
        const json = await rep.json();
        if (!json.ok) {
          dire(json.error || "La photo n'a pas pu être lue.", "error");
          return;
        }
        const remplis = remplir(form, json.champs || {});
        const manquants = 8 - remplis;
        dire(
          remplis + " champ" + (remplis > 1 ? "s" : "") + " rempli" + (remplis > 1 ? "s" : "") +
          " depuis la photo : vérifiez-les à chaque étape" +
          (manquants > 0 ? ", et complétez les " + manquants + " autre" + (manquants > 1 ? "s" : "") + "." : "."),
          "ok"
        );
      } catch (e) {
        // Réponse non JSON : session expirée, jeton CSRF invalide ou serveur injoignable
        dire("La lecture a échoué (session expirée ?). Rechargez la page puis réessayez.", "error");
      } finally {
        bloc.classList.remove("is-loading");
        bouton.disabled = !photo;
      }
    });
  }

  /* Remplit les champs lus et les marque « à vérifier ». Renvoie le nombre de champs remplis. */
  function remplir(form, champs) {
    let n = 0;
    form.querySelectorAll(".is-from-photo").forEach((el) => el.classList.remove("is-from-photo"));
    const type = champs.type_ressource;
    if (type) {
      const radio = form.querySelector(`input[name="type_ressource"][value="${type === "eau" ? "eau" : "electricite"}"]`);
      if (radio) {
        radio.checked = true;
        radio.dispatchEvent(new Event("change", { bubbles: true }));   // unité, exemples et aides du fournisseur
        const boite = radio.closest(".bill-option");
        if (boite) boite.classList.add("is-from-photo");
        n++;
      }
    }
    CHAMPS.forEach((nom) => {
      const valeur = champs[nom];
      const el = form.querySelector(`[name="${nom}"]:not([type="hidden"])`);
      if (!el || typeof valeur !== "string" || valeur === "") return;
      el.value = valeur;
      el.dispatchEvent(new Event("input", { bubbles: true }));
      el.dispatchEvent(new Event("change", { bubbles: true }));
      el.classList.add("is-from-photo");
      n++;
    });
    return n;
  }

  document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll("[data-bill-photo]").forEach(setup);
  });
})();
