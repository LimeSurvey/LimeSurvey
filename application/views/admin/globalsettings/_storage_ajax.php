<?php

/**
 * @since 2017-09-20
 * @author Olle Härstedt
 */

?>

<?php // Focused by globalsettings.js after "Calculate storage" ?>
<h2 id="global-settings-storage-heading" tabindex="-1"><?php eT('Overview'); ?></h2>
<?php // Name/value pairs: a description list instead of a table without headers ?>
<dl class="row border rounded mx-0">
    <dt class="col-8 py-2 fw-normal border-bottom"><?php eT('Survey storage'); ?></dt>
    <dd class="col-4 py-2 mb-0 border-bottom"><?php echo $surveySize; ?></dd>
    <dt class="col-8 py-2 fw-normal border-bottom"><?php eT('Themes storage'); ?></dt>
    <dd class="col-4 py-2 mb-0 border-bottom"><?php echo $templateSize; ?></dd>
    <dt class="col-8 py-2 fw-normal border-bottom"><?php eT('Label set storage'); ?></dt>
    <dd class="col-4 py-2 mb-0 border-bottom"><?php echo $labelSize; ?></dd>
    <dt class="col-8 py-2"><?php eT('Total storage'); ?></dt>
    <dd class="col-4 py-2 mb-0 fw-bold"><?php echo $totalStorage; ?></dd>
</dl>


<?php if ($surveys) : ?>
    <h2><?php eT('Survey storage'); ?></h2>
    <table class='table table-striped table-bordered'>
            <caption class="visually-hidden">
                <?php eT("Survey storage details"); ?>
            </caption>
        <thead>
            <tr>
                <th scope="col" style='width: 70%;'><?php eT('Survey'); ?></th>
                <th scope="col"><?php eT('Size'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($surveys as $survey) : ?>
        <tr>
            <td>
                <?php echo $survey['name']; ?>
                <?php if ($survey['deleted']) : ?>
                    (<?php echo $survey['sid']; ?>)
                <?php else : ?>
                    (<a class="ls-link" href="<?php echo $this->createUrl('surveyAdministration/view', array('surveyid' => $survey['sid'])); ?>"><?php echo $survey['sid']; ?></a>)
                <?php endif; ?>
            </td>
            <td>
                <?php echo $survey['size']; ?>
                <?php if ($survey['showPurgeButton']) : ?>
                    <?php // Deletes files irreversibly: asks for confirmation first, then sends a POST request ?>
                    <button
                        type="button"
                        class='float-end btn btn-outline-secondary btn-xs'
                        data-bs-toggle="modal"
                        data-bs-target="#confirmation-modal"
                        data-post-url="<?php echo $this->createUrl('surveyAdministration/purge', array('purge_sid' => $survey['sid'])); ?>"
                        data-message="<?php echo CHtml::encode(sprintf(gT('Do you really want to delete the files of survey %s?', 'unescaped'), $survey['sid'])); ?>"
                        data-title="<?php eT('Delete survey files'); ?>"
                        data-btnclass="btn-danger"
                        data-btntext="<?php eT('Delete'); ?>"
                        title="<?php echo CHtml::encode(sprintf(gT('Delete files of survey %s', 'unescaped'), $survey['sid'])); ?>"
                        aria-label="<?php echo CHtml::encode(sprintf(gT('Delete files of survey %s', 'unescaped'), $survey['sid'])); ?>"
                    >
                        <span class='ri-delete-bin-fill text-danger' aria-hidden="true"></span>
                    </button>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php if ($templates) : ?>
    <h2><?php eT('Themes storage'); ?></h2>
    <table class='table table-striped table-bordered'>
        <caption class="visually-hidden">
            <?php eT("Themes storage details"); ?>
        </caption>
        <thead>
            <tr>
                <th scope="col" style='width: 70%;'><?php eT('Theme'); ?></th>
                <th scope="col"><?php eT('Size'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($templates as $templates) : ?>
        <tr>
            <td><?php echo $templates['name']; ?></td>
            <td><?php echo $templates['size']; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
