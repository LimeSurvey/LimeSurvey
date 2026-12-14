<?php

/**
 * @since 2017-09-20
 * @author Olle Härstedt
 */

?>

<div class="container">
    <div class="ls-flex-column ls-space padding left-5 right-35 col-12">
        <?php // Live regions for "Calculate storage" (globalsettings.js): outside #global-settings-storage, which the result replaces ?>
        <div id="global-settings-storage-status" class="visually-hidden" role="status" aria-live="polite"
             data-loading="<?= CHtml::encode(gT('Loading...', 'unescaped')) ?>"></div>
        <div id="global-settings-storage-error" class="visually-hidden" role="alert"
             data-error="<?= CHtml::encode(gT('An error occurred.', 'unescaped')) ?>"></div>
        <div id='global-settings-storage' class="mb-3" aria-busy="false">
            <?php // Not a <label>: the name of the button stays its visible text "Calculate storage", this text is its description ?>
            <p class="form-label" id="global-settings-calculate-storage-description"><?=gT("Recalculates the storage used by all your files in the upload folders")?></p>
            <div class="">
                <input type='hidden' name='global-settings-storage-url' value='<?php echo Yii::app()->createUrl('admin/globalsettings', array('sa' => 'getStorageData')); ?>' />
                <button id='global-settings-calculate-storage' class='btn btn-outline-secondary ' type="button"
                        aria-describedby="global-settings-calculate-storage-description global-settings-calculate-storage-hint">
                    <i class="ri-settings-5-fill" aria-hidden="true"></i>&nbsp;
                    <?php eT('Calculate storage');?>
</button>
                <br/>
                <span class='hint' id="global-settings-calculate-storage-hint">
                    <?php eT('Depending on the number of uploaded files, this might take some time.');?>
                </span>
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label"  for='overwritefiles'><?php eT("Overwrite files with the same name when uploaded, moved or copied through the editor/file-manager?");?></label>
            <div>
                <?php $this->widget('ext.ButtonGroupWidget.ButtonGroupWidget', [
                    'name'          => 'overwritefiles',
                    'ariaLabel' => gT('Overwrite files with the same name when uploaded, moved or copied through the editor/file-manager?'),
                    'checkedOption' => App()->getConfig('overwritefiles') === 'Y' ? '1' : 0,
                    'selectOptions' => [
                        '1' => gT('On'),
                        '0' => gT('Off'),
                    ]
                ]); ?>
            </div>
        </div>
        <!-- Max size for db dump setting -->
        <div id="global-settings-max-size-for-db-dump-settings" class="mb-3">
            <label class="form-label" for='global-settings-max-size-for-db-dump'><?php eT("Set limit in megabytes for direct download of the database.");?></label>
            <div>
                <input class="form-control" aria-describedby="storage_ins" type="number" id="global-settings-max-size-for-db-dump" min="0" step="1" name="global-settings-max-size-for-db-dump" value="<?php echo App()->getConfig('maxDatabaseSizeForDump') ?? 256; ?>" />
                <span class='hint' id="storage_ins">
                    <?php eT('The recommended value is 256 MB. Depending on the system, a higher value could lead to slower performance.');?>
                </span>
            </div>
        </div>
    </div>
</div>
