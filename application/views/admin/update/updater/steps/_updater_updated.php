<?php

/**
 * This file display the Updater Update Message
 */

?>
<?php
    // Only ComfortUpdate itself was updated: LimeSurvey can be an older version without this view
    $view = '/admin/authentication/removeEditorData';
    $removeEditorData = $this->getViewFile($view) !== false ? $this->renderPartial($view, null, true) : '';
    $urlContinue = Yii::app()->createUrl("admin/update", array("update" => 'welcome', 'destinationBuild' => $destinationBuild));
?>
<h3 class="maintitle"><?php eT("ComfortUpdate needs to be updated");?></h3>
<div class="updater-background">
    <p class="success">
        <?php eT("ComfortUpdate has been updated!");?>
    </p>
    <p>
        <?php eT("You can now continue updating your LimeSurvey Installation.");?>
    </p>
</div>

<a id="backToMainMenu" class="btn btn-outline-secondary" onclick="<?= $removeEditorData ?>" href="<?php echo Yii::app()->createUrl("admin/authentication/sa/logout"); ?>" role="button" aria-disabled="false">
    <?php eT('Click this button to log out.'); ?>
</a>
