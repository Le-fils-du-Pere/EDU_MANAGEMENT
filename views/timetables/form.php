<?php

declare(strict_types=1);

use App\Models\Timetable;

/**
 * Formulaire de planification / modification d'un créneau horaire (EF-25).
 * Validation serveur + contrôle de conflit (enseignant, salle, classe).
 */
$current = is_array($slot ?? null) ? $slot : null;
$isEdit = $current !== null;
$actionUrl = $isEdit ? '/timetables/edit' : '/timetables/create';
$dayLabels = is_array($days ?? null) ? $days : Timetable::DAYS;
$staffList = is_array($staffOptions ?? null) ? $staffOptions : [];
$subjectList = is_array($subjects ?? null) ? $subjects : [];
$classList = is_array($classes ?? null) ? $classes : [];
$roomList = is_array($rooms ?? null) ? $rooms : [];
?>
<section class="card" aria-labelledby="tt-form-title">
  <div class="card-header">
    <div>
      <h2 id="tt-form-title" class="card-title">
        <?= $isEdit ? 'Modifier le créneau' : 'Planifier un nouveau créneau' ?>
      </h2>
      <p class="card-subtitle">
        Les créneaux consécutifs (ex. 08:00–10:00 puis 10:00–12:00) sont acceptés ; tout chevauchement est refusé.
        <?php if (($user['role'] ?? '') === 'ADMIN'): ?>
          Si l’enseignant n’est pas affecté à la matière et à la classe, le créneau est enregistré avec un avertissement.
        <?php else: ?>
          L’enseignant doit déjà être affecté à la matière et à la classe.
        <?php endif; ?>
      </p>
    </div>
    <a href="/timetables" class="btn btn-secondary">Retour à l’emploi du temps</a>
  </div>

  <form method="post" action="<?= e($actionUrl) ?>" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
    <?php if ($isEdit): ?>
      <input type="hidden" name="timetable_id" value="<?= e($current['timetable_id']) ?>">
    <?php endif; ?>

    <div class="form-group">
      <label for="staff_id">Enseignant *</label>
      <select id="staff_id" name="staff_id" required>
        <option value="">Sélectionner un enseignant…</option>
        <?php foreach ($staffList as $st): ?>
          <option
            value="<?= e($st['staff_id']) ?>"
            <?= (int) ($current['staff_id'] ?? 0) === (int) $st['staff_id'] ? ' selected' : '' ?>
          ><?= e($st['name']) ?> — <?= e($st['position']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="subject_id">Matière *</label>
      <select id="subject_id" name="subject_id" required>
        <option value="">Sélectionner une matière…</option>
        <?php foreach ($subjectList as $sub): ?>
          <option
            value="<?= e($sub['subject_id']) ?>"
            <?= (int) ($current['subject_id'] ?? 0) === (int) $sub['subject_id'] ? ' selected' : '' ?>
          ><?= e($sub['subject_name']) ?> (<?= e($sub['department_name']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="class_label">Classe *</label>
      <input
        type="text"
        id="class_label"
        name="class_label"
        list="tt-classes"
        value="<?= e($current['class_label'] ?? '') ?>"
        placeholder="Ex. DEV-1A"
        required
      >
      <?php if ($classList !== []): ?>
        <datalist id="tt-classes">
          <?php foreach ($classList as $c): ?>
            <option value="<?= e($c) ?>"></option>
          <?php endforeach; ?>
        </datalist>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="room">Salle *</label>
      <input
        type="text"
        id="room"
        name="room"
        list="tt-rooms"
        value="<?= e($current['room'] ?? '') ?>"
        placeholder="Ex. Salle B1"
        required
      >
      <?php if ($roomList !== []): ?>
        <datalist id="tt-rooms">
          <?php foreach ($roomList as $r): ?>
            <option value="<?= e($r) ?>"></option>
          <?php endforeach; ?>
        </datalist>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="day">Jour *</label>
      <select id="day" name="day" required>
        <?php foreach ($dayLabels as $key => $label): ?>
          <option
            value="<?= e($key) ?>"
            <?= strtolower((string) ($current['day'] ?? 'lundi')) === $key ? ' selected' : '' ?>
          ><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="start_time">Heure de début *</label>
      <input
        type="time"
        id="start_time"
        name="start_time"
        value="<?= e(isset($current['start_time']) ? Timetable::formatTime((string) $current['start_time']) : '08:00') ?>"
        required
      >
    </div>

    <div class="form-group">
      <label for="end_time">Heure de fin *</label>
      <input
        type="time"
        id="end_time"
        name="end_time"
        value="<?= e(isset($current['end_time']) ? Timetable::formatTime((string) $current['end_time']) : '10:00') ?>"
        required
      >
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">
        <?= $isEdit ? 'Enregistrer les modifications' : 'Planifier le créneau' ?>
      </button>
      <a href="/timetables" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</section>
