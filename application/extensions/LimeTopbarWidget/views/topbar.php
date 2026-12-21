<?php
/** @var string $leftSide this could be a simple text or a breadcrumb */
/** @var ButtonWidget[] $middle */
/** @var ButtonWidget[] $rightSide */
/** @var bool $isBreadCrumb */
/** @var string $titleBackLink */
/** @var array $titleParents parent pages of the title: [['text' => ..., 'href' => ...], ...] */
/** @var bool $editorEnabled */
?>

<div class="topbar sticky-top <?php if ($editorEnabled) {
    echo 'editor';
                              } ?>" id="pjax-content">
    <div class="container-fluid">
        <div class="row">
            <!-- Title or breadcrumb -->
            <div class="ls-breadcrumb col-12">
                <?php // flex-wrap and text-break: long titles wrap instead of being cut off on narrow screens or when zoomed in ?>
                <div class="align-items-center d-flex flex-wrap">
                    <?php
                    if ($titleBackLink !== null) {
                        // Keep the back link outside <h1> so it is announced only as a link, not with heading level.
                        echo '<a class="h1 me-1 ls-link" href="' . CHtml::encode($titleBackLink) . '" aria-label="' . gT('Back') . '">'
                            . '<i class="ri-arrow-left-s-line" aria-hidden="true"></i></a>';
                    }
                    ?>
                    <?php if (!empty($titleParents)) : ?>
                        <?php // Breadcrumb navigation with the parent pages; the page heading stays outside the navigation landmark.
                        // LayoutHelper::getTitleParents() returns no parents for pages with a survey title bar ?>
                        <nav aria-label="<?= gT('Breadcrumb') ?>">
                            <ol class="list-unstyled d-flex flex-wrap align-items-center mb-0 h1">
                                <?php foreach ($titleParents as $titleParent) : ?>
                                    <li>
                                        <a class="ls-link" href="<?= CHtml::encode($titleParent['href']) ?>"><?= CHtml::encode($titleParent['text']) ?></a>
                                        <span class="text-muted mx-1" aria-hidden="true">/</span>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        </nav>
                    <?php endif; ?>
                    <?php if (!$isBreadCrumb) : ?>
                        <h1 class="h1 mb-0 text-break"><?= $leftSide ?></h1>
                    <?php else : ?>
                        <?= $leftSide ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- middle part with buttons -->
            <div class="ls-topbar-buttons pjax col">
                <?php
                if ($middle !== null) {
                    echo $middle;
                }
                ?>
            </div>

            <!-- left part with buttons -->
            <div class="ls-topbar-buttons pjax col-md-auto text-end">
                <?php
                if ($rightSide !== null) {
                    echo $rightSide;
                }
                ?>
            </div>

        </div>
    </div>
</div>
