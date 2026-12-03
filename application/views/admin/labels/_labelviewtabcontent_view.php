<?php
$i = 0;
$first = true;
$sortorderids = '';
$codeids = '';
?>

<?php // Announces the new position of a label moved with the keyboard (labels.js) ?>
<div id="label-move-status" class="visually-hidden" role="status" aria-live="polite" aria-atomic="true"
     data-message="<?= CHtml::encode(gT('%1$s moved to position %2$s of %3$s', 'unescaped')) ?>"></div>
<div class="tab-content">
    <?php foreach ($lslanguages as $lslanguage) : ?>
        <div id="neweditlblset<?php echo (int) $i ?>"
             class="table-responsive tab-pane lang-<?= $lslanguage ?> <?= $i === 0 ? "active show first" : "not_first" ?>"
             role="tabpanel"
             aria-labelledby="labelview-lang-tab-<?php echo (int) $i ?>">
            <input type='hidden' class='lslanguage' value='<?= $lslanguage ?>' <?= $i === 0 ? 'id="lslanguagemain"' : '' ?>/>
            <table class='answertable table table-hover'>
                <caption class="sr-only">
                    <?php echo sprintf(gT("Labels for language: %s"), getLanguageNameFromCode($lslanguage, false)) ?>
                </caption>
                <thead>
                <tr>
                    <?php // The ids are used to name the input fields of the rows (labelRow.twig) ?>
                    <?php if ($first && $updatePermission) : ?>
                        <th><?php eT('Position'); ?></th>
                    <?php endif; ?>
                    <th id="labelth-code-<?= $lslanguage ?>"><?php eT("Code") ?></th>
                    <th id="labelth-assessment-<?= $lslanguage ?>"><?php eT("Assessment value") ?></th>
                    <th id="labelth-title-<?= $lslanguage ?>"><?php eT("Title") ?></th>
                    <?php if ($updatePermission) : ?>
                        <th><?php eT("Action") ?></th>
                    <?php endif; ?>
                </tr>
                </thead>

                <tbody>
                <?php $position = 0;
                $alternate = false; ?>

                    <?php foreach ($results as $row) : ?>
                        <?php
                        $sortorderids = $sortorderids . ' ' . $lslanguage . '_' . $row['sortorder'];
                        if ($first) {
                            $codeids = $codeids . ' ' . $row['sortorder'];
                        }
                        ?>
                        <?= Yii::app()->twigRenderer->renderViewFromFile(
                            '/application/views/admin/labels/labelRow.twig',
                            [
                                'language' => $lslanguage,
                                'first' => $first,
                                'rowId' => $row['sortorder'],
                                'code' => $row['code'],
                                'assessmentValue' => $row['assessment_value'],
                                'title' => array_key_exists($lslanguage, $row->labell10ns) ? $row->labell10ns[$lslanguage]->title : '',
                                'hasLabelSetUpdatePermission' => $updatePermission,
                            ],
                            true
                        ); ?>
                        <?php  $position++; ?>
                    <?php  endforeach; ?>
                </tbody>
            </table>

            <!-- Action Buttons Quick Add and Save Changes -->
            <div class="action-buttons text-end">
                <?php $i++;
                if ($updatePermission) : ?>
                    <button type="button" id='btnquickadd_<?php echo $i ?>' class="btnquickadd btn btn-outline-secondary " data-bs-toggle="modal"
                            data-bs-target="#quickadd">
                        <?php eT('Quick-add labels') ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <?php $first = false; ?>
    <?php endforeach ?>
</div>
