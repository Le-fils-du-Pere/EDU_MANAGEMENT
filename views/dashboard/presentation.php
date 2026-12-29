<?php

declare(strict_types=1);

/**
 * Présentation de l'application en vidéo. Rien n'est téléchargé avant l'appui sur lecture, hormis l'image d'attente.
 */
?>
<section class="card" aria-labelledby="presentation-title">
  <div class="card-header">
    <div>
      <h2 id="presentation-title" class="card-title">Vidéo de présentation</h2>
      <p class="card-subtitle">10 secondes, avec du son. Appuyez sur lecture pour la démarrer.</p>
    </div>
  </div>
  <video class="presentation-video" controls playsinline preload="none" width="1280" height="670" poster="/assets/images/presentation.webp" aria-labelledby="presentation-title">
    <source src="/assets/videos/presentation.mp4" type="video/mp4">
    Votre navigateur ne lit pas cette vidéo. <a href="/assets/videos/presentation.mp4">Télécharger la vidéo</a>
  </video>
  <p class="presentation-note"><strong>Texte de la vidéo :</strong> « Gérez efficacement votre établissement. Suivez les étudiants et les cours. Pilotez en temps réel sur tous vos écrans. Ensemble, bâtissons une éducation d’excellence. »</p>
  <p class="form-hint presentation-note">Film promotionnel : les écrans et les chiffres montrés sont des illustrations. Le menu de l’application indique les fonctions disponibles pour votre rôle.</p>
</section>
