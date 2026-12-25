<?php

/**
 * $aErrors string[]
 * $class : extraclass (optional ? ) (@see ??: http://twig.sensiolabs.org/doc/templates.html#other-operators)
 *
 */

?>
<?php if (count($aErrors) > 1) : ?>
<ul class='<?php echo $class ?? "" ?> alert alert-danger list-unstyled'>
    <?php foreach ($aErrors as $key => $error) : ?>
    <li><?php echo $error; ?></li>
    <?php endforeach; ?>
</ul>
<?php else : ?>
<p class='<?php echo isset($class) ? $class . " " : "" ?> alert alert-danger'>
    <?php echo reset($aErrors); ?>
</p>
<?php endif; ?>
