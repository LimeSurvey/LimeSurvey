<?php

/**
 * View for a selector modal with preview capabilities and a grouped structure
 */

?>

<?php //The modal ?>
<input id="<?= $this->widgetsJsName ?>" name="<?= $this->widgetsJsName ?>" value="<?= $this->value ?>" type="hidden"/>
<?php $modalTitleId = 'selector__' . $this->widgetsJsName . '-modal-title'; ?>
<div class="modal fade previewModalWidget" tabindex="-1" role="dialog" aria-modal="true"
     aria-labelledby="<?= $modalTitleId ?> <?= $modalTitleId ?>-dialogsr" id="selector__<?= $this->widgetsJsName ?>-modal">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="<?= $modalTitleId ?>"><?= gT($this->modalTitle) ?></h2>
                <?php // Only read as part of the dialog name ("…, Dialog"), see /layouts/partial_modals/modal_header.php ?>
                <span class="visually-hidden" id="<?= $modalTitleId ?>-dialogsr" aria-hidden="true"><?= gT('Dialog') ?></span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= gT('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-4 ls-ba">
                        <?php // An accordion: each group is a heading with a button that shows or hides the list of its items ?>
                        <div class="accordion" id="accordion_<?= $this->widgetsJsName ?>">
                            <?php foreach ($this->groupStructureArray as $sGroupTitle => $aGroupArray) { ?>
                                <div class="accordion-item">
                                    <h3 class="accordion-header">
                                        <button
                                            type="button"
                                            id="heading_<?= $sGroupTitle ?>"
                                            class="accordion-button collapsed"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#collapsible_<?= $sGroupTitle ?>"
                                            aria-expanded="false"
                                            aria-controls="collapsible_<?= $sGroupTitle ?>"
                                        >
                                            <?= $aGroupArray[$this->groupTitleKey] ?>
                                        </button>
                                    </h3>

                                    <div
                                        id="collapsible_<?= $sGroupTitle ?>"
                                        class="accordion-collapse collapse"
                                        role="region"
                                        aria-labelledby="heading_<?= $sGroupTitle ?>"
                                        data-bs-parent="#accordion_<?= $this->widgetsJsName ?>"
                                    >
                                        <div class="accordion-body ls-space padding all-0">
                                            <?php // The items are buttons in a list, the selected one is marked with aria-current (previewModalWidget.js) ?>
                                            <ul class="list-group list-unstyled ls-space margin all-0">
                                                <?php foreach ($aGroupArray[$this->groupItemsKey] as $aItemContent) { ?>
                                                    <li>
                                                    <a
                                                        href="#"
                                                        role="button"
                                                        class="list-group-item rounded-0 selector__Item--select-<?= $this->widgetsJsName ?> <?= @$aItemContent['htmlclasses'] ?>"
                                                        data-selector="<?= !empty($aItemContent['class']) ? $aItemContent['class'] : $aItemContent['type'] ?>"
                                                        data-key="<?= $aItemContent['type'] ?>"
                                                        data-item-value='<?= json_encode([
                                                            "key"       => $aItemContent['type'],
                                                            "title"     => htmlentities((string) $aItemContent['title']),
                                                            "itemArray" => $aItemContent
                                                        ]); ?>'
                                                        <?= @$aItemContent['extraAttributes'] ?>
                                                    >
                                                        <?= $aItemContent['title'] ?>
                                                        <?php if (YII_DEBUG) {
                                                            ?>
                                                            <em class="small"><?= gT($this->debugKeyCheck) ?> <?= $aItemContent['type'] ?></em>
                                                            <?php
                                                        } ?>
                                                    </a>
                                                    </li>
                                                <?php } ?>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                    <div class="col-8">
                        <div class="row">
                            <div class="col-12">
                                <h3>
                                    <p id="selector__<?= $this->widgetsJsName ?>-currentSelected"><?= $this->currentSelected ?></p>
                                </h3>
                            </div>
                        </div>
                        <div class="row" id="selector__<?= $this->widgetsJsName ?>-detailPage">
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <?= gT($this->closeButton) ?>
                </button>
                <button type="button" id="selector__select-this-<?= $this->widgetsJsName ?>" class="btn btn-primary">
                    <?= gT($this->selectButton) ?>
                </button>
            </div>
        </div>
    </div>
</div>
