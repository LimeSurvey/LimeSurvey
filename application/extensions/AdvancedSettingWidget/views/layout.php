<?php
$labelAttr = in_array($this->setting['inputtype'], AdvancedSettingWidget::SINGLEINPUTTYPE) && !$this->setting['i18n'] ? 'for="' : 'id="label-';
$labelAttr .= CHtml::getIdByName($inputBaseName) . '"';
?>

<div class="mb-3 <?= $this->setting['hidden'] ? 'd-none' : '' ?>">
    <div class="question-option-general-setting-block">
        <div class="col-12">
            <label <?= $labelAttr ?>>
                <?= gT($this->setting['caption']) ?>
            </label>
        <!-- TODO: Object method $setting->isLocalized(). -->
        <?php if ($this->setting['i18n']) : ?>
            <i
                class="ri-earth-fil"
                data-bs-toggle="tooltip"
                title="<?= gT("This setting is localized") ?>"
            ></i>
        <?php endif; ?>
        <?php if ($this->setting['help']) : ?>
            <a
                role="button"
                data-bs-toggle="collapse"
                data-bs-target="[id=&quot;help-<?= $selectorId; ?>&quot;]"
                href="#help-<?= CHtml::getIdByName($inputBaseName); ?>"
                aria-expanded="false"
                aria-controls="help-<?= CHtml::getIdByName($inputBaseName); ?>"
            ><i
                class="ri-information-fill"
                data-bs-toggle="tooltip"
                data-bs-html="true"
                title="<?= CHtml::encode($this->setting['help']) ?>"
            > </i><span class="visually-hidden"><?= CHtml::encode(sprintf(gT('Show help: %s', 'unescaped'), strip_tags((string) gT($this->setting['caption'], 'unescaped')))); ?></span> </a>
            <div class="help-block collapse" id="help-<?= CHtml::getIdByName($inputBaseName); ?>"><?= $this->setting['help']; ?></div>
        <?php endif; ?>
        </div>
        <?php if (!empty($disabled)) : ?>
            <fieldset disabled class="w-100 border-0 p-0 m-0">
                <?= $content ?>
            </fieldset>
        <?php else : ?>
            <?= $content ?>
        <?php endif; ?>
    </div>
</div>
