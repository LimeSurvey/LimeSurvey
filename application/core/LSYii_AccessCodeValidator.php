<?php

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
 * LimeSurvey
 * Copyright (C) 2007-2026 The LimeSurvey Project Team
 * All rights reserved.
 * License: GNU/GPL License v2 or later, see LICENSE.php
 * LimeSurvey is free software. This version may have been modified pursuant
 * to the GNU General Public License, and as distributed it includes or
 * is derivative of works licensed under the GNU General Public License or
 * other free or open source software licenses.
 * See COPYRIGHT.php for copyright notices and details.
 *
 */

/**
 * Validates a new or changed participant access code.
 * The access code is refused if it contains characters that are not allowed, surrounding whitespace is removed.
 * An access code already saved and not changed is left as it is, even if it doesn't match the current allowed characters.
 */
class LSYii_AccessCodeValidator extends CValidator
{
    /**
     * Validate the access code of the model.
     * @param CModel $object the model being validated
     * @param string $attribute the attribute being validated
     * @return void
     */
    protected function validateAttribute($object, $attribute)
    {
        // An array or object (e.g. posted through the API) is not an access code, don't convert it to a string
        if (is_array($object->$attribute) || is_object($object->$attribute)) {
            $this->addError($object, $attribute, Yii::t('yii', '{attribute} is invalid.'));
            return;
        }
        if ($object instanceof LSActiveRecord && !$object->isAttributeModifiedFromStored($attribute)) {
            return;
        }
        $accessCode = trim((string) $object->$attribute);
        if ($accessCode !== Token::sanitizeToken($accessCode)) {
            $this->addError($object, $attribute, gT("The access code contains characters that are not allowed."));
            return;
        }
        $object->$attribute = $accessCode;
    }
}
