<?php
/**
 * Modal header fragment (title + close).
 *
 * For screen readers: the parent .modal should have role="dialog", aria-modal="true",
 * and aria-labelledby listing first the title id, then the dialog role hint id (in that order),
 * e.g. aria-labelledby="myModal-title myModal-title-dialogsr"
 * so the accessible name is announced as the heading text, then "Dialog".
 *
 * @var string $modalTitle Dialog title text (plain; will be HTML-encoded).
 * @var string|null $modalTitleId Id for the title element; when set, a hidden "Dialog" span is output with id "{$modalTitleId}-dialogsr".
 * @var string|null $modalTitleClass Heading size class of the title, "h1" by default.
 */
/** @var string $modalTitle */
/** @var string|null $modalTitleId */
$modalTitleId = isset($modalTitleId) ? $modalTitleId : null;
$modalTitleClass = !empty($modalTitleClass) ? $modalTitleClass : 'h1';
$modalDialogSrId = !empty($modalTitleId) ? $modalTitleId . '-dialogsr' : null;
?>

<div class="modal-header">
    <h2 class="modal-title <?= CHtml::encode($modalTitleClass) ?>"<?= !empty($modalTitleId) ? ' id="' . CHtml::encode($modalTitleId) . '"' : '' ?>>
        <?php echo $modalTitle; ?>
    </h2>
    <?php if (!empty($modalTitleId) && !empty($modalDialogSrId)) : ?>
        <?php // aria-hidden: only read as part of the dialog name, not again when reading the dialog content ?>
        <span class="visually-hidden" id="<?= CHtml::encode($modalDialogSrId) ?>" aria-hidden="true"><?= gT('Dialog') ?></span>
    <?php endif; ?>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= gT('Close') ?>"></button>
</div>
