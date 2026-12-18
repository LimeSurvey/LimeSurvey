<div id="advanced-options-container">
<?php foreach ($advancedSettings as $category => $settings) : ?>
    <?php
    // Themes and plugins can use any category name: "#id" is not always a valid selector, [id="..."] is.
    $categoryId = CHtml::getIdByName($category);
    ?>
    <div class="accordion-item panel-advancedquestionsettings border-top-0 rounded-0" id="<?= CHtml::encode($categoryId); ?>">
        <h2 class="accordion-header" id="<?= CHtml::encode($categoryId); ?>-heading">
            <button
                class="selector--questionEdit-collapse accordion-button collapsed rounded-0"
                id="button-collapse-<?= CHtml::encode($categoryId); ?>"
                role="button"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="[id=&quot;collapse-<?= CHtml::encode(addslashes($categoryId)); ?>&quot;]"
                data-bs-parent="#accordion"
                href="#collapse-<?= CHtml::encode($categoryId); ?>"
                aria-expanded="false"
                aria-controls="collapse-<?= CHtml::encode($categoryId); ?>"
            >
                <?= gT($category); ?>
            </button>
        </h2>
        <div
            id="collapse-<?= CHtml::encode($categoryId); ?>"
            class="accordion-collapse collapse"
            data-bs-parent="#accordion"
            role="tabpanel"
            aria-labelledby="<?= CHtml::encode($categoryId); ?>-heading"
        >
            <div class="accordion-body">
                <?php foreach ($settings as $setting) : ?>
                    <?php $this->widget(
                        'ext.AdvancedSettingWidget.AdvancedSettingWidget',
                        ['setting' => $setting, 'survey' => $oSurvey]
                    ); ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>
