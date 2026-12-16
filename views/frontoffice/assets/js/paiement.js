/* ============================================================
   WASLA — paiement.js (Module 2, Hiba) : page « Payer ma facture »
   Affiche le formulaire de carte de Stripe (Stripe Elements) dans la page WASLA.
   - la carte est envoyée par Stripe.js DIRECTEMENT à Stripe : elle ne passe jamais par notre serveur ;
   - après le paiement, Stripe renvoie le citoyen sur paiement-retour, où le serveur VÉRIFIE le paiement
     auprès de Stripe avant de marquer la facture comme payée.
   Aucune donnée n'est insérée avec innerHTML : les messages d'erreur passent par textContent.
   ============================================================ */
(function () {
  "use strict";

  const form = document.getElementById("pay-form");
  if (!form) {
    return;
  }
  const bouton = document.getElementById("pay-bouton");
  const erreur = document.getElementById("pay-erreur");
  const zone = document.getElementById("payment-element");

  const afficherErreur = (message) => {
    erreur.textContent = message;
    erreur.hidden = false;
  };

  if (typeof window.Stripe !== "function") {
    zone.textContent = "";
    afficherErreur("Le module de paiement n'a pas pu être chargé. Vérifiez votre connexion Internet puis rechargez la page.");
    return;
  }

  const sombre = document.documentElement.getAttribute("data-theme") !== "light";
  const stripe = window.Stripe(form.dataset.pk, { locale: "fr" });
  const elements = stripe.elements({
    clientSecret: form.dataset.secret,
    appearance: {
      theme: sombre ? "night" : "stripe",
      variables: { colorPrimary: "#38e1ff", borderRadius: "12px", fontFamily: "system-ui, sans-serif" },
    },
  });
  // Carte bancaire seulement ; pas de portefeuilles (Apple Pay / Google Pay)
  const champCarte = elements.create("payment", {
    layout: "tabs",
    wallets: { applePay: "never", googlePay: "never" },
  });
  zone.textContent = "";
  champCarte.mount(zone);
  champCarte.on("ready", () => {
    bouton.disabled = false;
  });
  champCarte.on("change", () => {
    erreur.hidden = true;
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (bouton.disabled) {
      return;
    }
    bouton.disabled = true;
    erreur.hidden = true;
    const { error } = await stripe.confirmPayment({
      elements,
      confirmParams: { return_url: form.dataset.retour },
    });
    // Sans erreur, Stripe redirige vers paiement-retour : on n'arrive ici qu'en cas de problème (carte refusée…)
    if (error) {
      afficherErreur(error.message || "Le paiement n'a pas pu être effectué. Vérifiez votre carte et réessayez.");
      bouton.disabled = false;
    }
  });
})();
