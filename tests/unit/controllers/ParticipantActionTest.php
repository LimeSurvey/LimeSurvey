<?php

namespace ls\tests\controllers;

use ls\tests\TestBaseClass;

/**
 * Test the participantsaction controller class.
 */
class ParticipantActionTest extends TestBaseClass
{
    /** @var \User User with only the global participant panel create permission */
    private static $createOnlyUser;

    /** @var \User User with only the global participant panel read permission */
    private static $readOnlyUser;

    /**
     * Creates users with only the global participant panel create or read permission.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$createOnlyUser = self::createUserWithPermissions(
            [
                'users_name' => 'cpdb_create_only',
                'full_name' => 'cpdb_create_only',
                'email' => 'cpdb_create_only@example.com',
                'lang' => 'auto',
                'password' => 'cpdb_create_only',
                'parent_id' => 1,
            ],
            [
                'auth_db' => ['read' => 'on'],
                'participantpanel' => ['create' => 'on'],
            ]
        );
        self::$readOnlyUser = self::createUserWithPermissions(
            [
                'users_name' => 'cpdb_read_only',
                'full_name' => 'cpdb_read_only',
                'email' => 'cpdb_read_only@example.com',
                'lang' => 'auto',
                'password' => 'cpdb_read_only',
                'parent_id' => 1,
            ],
            [
                'auth_db' => ['read' => 'on'],
                'participantpanel' => ['read' => 'on'],
            ]
        );
    }

    /**
     * Removes the test users and any participants left behind by failed tests.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        foreach ([self::$createOnlyUser, self::$readOnlyUser] as $user) {
            \Participant::model()->deleteAllByAttributes(['owner_uid' => $user->uid]);
            \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
            $user->delete();
        }
        \Yii::app()->session['loginID'] = null;
    }

    /**
     * Users without global create permission must not get the form to add a participant.
     *
     * @return void
     */
    public function testUserWithoutCreatePermissionCannotOpenAddParticipantModal()
    {
        \Yii::app()->session['loginID'] = self::$readOnlyUser->uid;
        $called = $this->runParticipantsAction('openEditParticipant', []);

        $this->assertEquals('outputNoPermission', $called);
    }

    /**
     * Owners without global delete permission can delete their own participants.
     *
     * @return void
     */
    public function testOwnerWithoutGlobalDeletePermissionCanDeleteOwnParticipant()
    {
        $participant = $this->createParticipant(self::$createOnlyUser->uid);

        \Yii::app()->session['loginID'] = self::$createOnlyUser->uid;
        $called = $this->runParticipantsAction('deleteParticipant', [
            'selectedoption' => 'po',
            'participant_id' => $participant->participant_id,
        ]);

        $this->assertEquals('outputSuccess', $called);
        $this->assertNull(\Participant::model()->findByPk($participant->participant_id));
    }

    /**
     * Users without global delete permission must not delete participants of other users.
     *
     * @dataProvider deleteOptionProvider
     * @param string $selectedOption
     * @return void
     */
    public function testUserWithoutGlobalDeletePermissionCannotDeleteForeignParticipant($selectedOption)
    {
        $participant = $this->createParticipant(1);

        \Yii::app()->session['loginID'] = self::$createOnlyUser->uid;
        $called = $this->runParticipantsAction('deleteParticipant', [
            'selectedoption' => $selectedOption,
            'participant_id' => $participant->participant_id,
        ]);

        $this->assertEquals('outputNoPermission', $called);
        $this->assertNotNull(\Participant::model()->findByPk($participant->participant_id));
        $this->assertTrue($participant->delete());
    }

    /**
     * Users without global delete permission do not get the delete modal for participants of other users,
     * an unknown participant answers with an error instead of a PHP warning.
     *
     * @return void
     */
    public function testUserWithoutGlobalDeletePermissionCannotOpenDeleteModalForForeignParticipant()
    {
        $foreignParticipant = $this->createParticipant(1);

        \Yii::app()->session['loginID'] = self::$createOnlyUser->uid;
        $calledForeign = $this->runParticipantsAction('openDeleteParticipant', [
            'participant_id' => $foreignParticipant->participant_id,
        ]);
        $calledUnknown = $this->runParticipantsAction('openDeleteParticipant', [
            'participant_id' => 'does-not-exist',
        ]);

        $this->assertEquals('outputNoPermission', $calledForeign);
        $this->assertEquals('outputError', $calledUnknown);
        $this->assertTrue($foreignParticipant->delete());
    }

    /**
     * The attribute values of a participant are only returned to users who may see the participant.
     *
     * @return void
     */
    public function testAttributeJsonOnlyForReadableParticipant()
    {
        $foreignParticipant = $this->createParticipant(1);

        \Yii::app()->session['loginID'] = self::$createOnlyUser->uid;
        $_GET['pid'] = $foreignParticipant->participant_id;
        ob_start();
        $calledWithoutPermission = $this->runParticipantsAction('getAttributeJson', []);
        $outputWithoutPermission = ob_get_clean();

        \Yii::app()->session['loginID'] = self::$readOnlyUser->uid;
        ob_start();
        $calledWithPermission = $this->runParticipantsAction('getAttributeJson', []);
        $outputWithPermission = ob_get_clean();
        unset($_GET['pid']);

        $this->assertEquals('outputNoPermission', $calledWithoutPermission);
        $this->assertSame('', $outputWithoutPermission);
        $this->assertNull($calledWithPermission);
        $this->assertNotEmpty(json_decode($outputWithPermission));
        $this->assertTrue($foreignParticipant->delete());
    }

    /**
     * A share of one participant gives access to the attribute values of that participant only.
     *
     * @return void
     */
    public function testAttributeJsonShareDoesNotOpenOtherParticipants()
    {
        $sharedParticipant = $this->createParticipant(1);
        $unsharedParticipant = $this->createParticipant(1);
        $share = new \ParticipantShare();
        $share->participant_id = $sharedParticipant->participant_id;
        $share->share_uid = self::$createOnlyUser->uid;
        $share->date_added = date('Y-m-d H:i:s');
        $share->can_edit = 0;
        $this->assertTrue($share->save());

        \Yii::app()->session['loginID'] = self::$createOnlyUser->uid;
        \Yii::app()->user->setId(self::$createOnlyUser->uid);
        $_GET['pid'] = $sharedParticipant->participant_id;
        ob_start();
        $calledShared = $this->runParticipantsAction('getAttributeJson', []);
        $outputShared = ob_get_clean();

        $_GET['pid'] = $unsharedParticipant->participant_id;
        ob_start();
        $calledUnshared = $this->runParticipantsAction('getAttributeJson', []);
        $outputUnshared = ob_get_clean();
        unset($_GET['pid']);

        $this->assertNull($calledShared);
        $this->assertNotEmpty(json_decode($outputShared));
        $this->assertEquals('outputNoPermission', $calledUnshared);
        $this->assertSame('', $outputUnshared);
        $this->assertTrue($share->delete());
        $this->assertTrue($sharedParticipant->delete());
        $this->assertTrue($unsharedParticipant->delete());
    }

    /**
     * Delete options of the participant delete action.
     *
     * @return array<string, string[]>
     */
    public static function deleteOptionProvider()
    {
        return [
            'central panel only' => ['po'],
            'central panel and surveys' => ['ptt'],
            'central panel, surveys and responses' => ['ptta'],
        ];
    }

    /**
     * A mass delete by a user without global delete permission only deletes the participants they own.
     *
     * @return void
     */
    public function testMassDeleteWithoutGlobalDeletePermissionOnlyDeletesOwnParticipants()
    {
        $ownParticipant = $this->createParticipant(self::$createOnlyUser->uid);
        $foreignParticipant = $this->createParticipant(1);

        \Yii::app()->session['loginID'] = self::$createOnlyUser->uid;
        $called = $this->runParticipantsAction('deleteParticipant', [
            'selectedoption' => 'po',
            'sItems' => json_encode([$ownParticipant->participant_id, $foreignParticipant->participant_id]),
        ]);

        $this->assertEquals('outputSuccess', $called);
        $this->assertNull(\Participant::model()->findByPk($ownParticipant->participant_id));
        $this->assertNotNull(\Participant::model()->findByPk($foreignParticipant->participant_id));
        $this->assertTrue($foreignParticipant->delete());
    }

    /**
     * Deleting participants from the central panel and their surveys must not delete participants of other users,
     * even if all of them are linked to a survey where the user may delete survey participants.
     *
     * @return void
     */
    public function testDeleteParticipantTokenOnlyDeletesOwnParticipants()
    {
        // The survey owner has all permissions on the survey, including deleting survey participants
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_143933.lss', self::$createOnlyUser->uid);
        \Token::createTable(self::$surveyId);

        $ownParticipant = $this->createParticipant(self::$createOnlyUser->uid);
        $foreignParticipant = $this->createParticipant(1);
        foreach ([$ownParticipant, $foreignParticipant] as $participant) {
            $surveyLink = new \SurveyLink();
            $surveyLink->participant_id = $participant->participant_id;
            $surveyLink->token_id = 0;
            $surveyLink->survey_id = self::$surveyId;
            $surveyLink->date_created = date('Y-m-d H:i:s');
            $this->assertTrue($surveyLink->save());
        }

        \Yii::app()->session['loginID'] = self::$createOnlyUser->uid;
        \Participant::model()->deleteParticipantToken(
            $ownParticipant->participant_id . ',' . $foreignParticipant->participant_id
        );

        $this->assertNull(\Participant::model()->findByPk($ownParticipant->participant_id));
        $this->assertNotNull(\Participant::model()->findByPk($foreignParticipant->participant_id));
        \SurveyLink::model()->deleteAllByAttributes(['survey_id' => self::$surveyId]);
        $this->assertTrue($foreignParticipant->delete());
    }

    /**
     * Changing the visibility of an attribute answers with a message for the user.
     *
     * @return void
     */
    public function testChangeAttributeVisibilityAnswersWithMessage()
    {
        $attributeName = $this->createAttributeName('FALSE', 'N');

        \Yii::app()->session['loginID'] = 1;
        ob_start();
        $this->runParticipantsAction('changeAttributeVisibility', [
            'attribute_id' => $attributeName->attribute_id,
            'visible' => '1',
        ]);
        $response = json_decode(ob_get_clean(), true);

        $this->assertTrue($response['success']);
        $this->assertNotEmpty($response['message']);
        $this->assertArrayNotHasKey('debug', $response);
        $this->assertEquals('TRUE', \ParticipantAttributeName::model()->findByPk($attributeName->attribute_id)->visible);
        $this->assertTrue($attributeName->delete());
    }

    /**
     * Changing the encryption of an attribute answers with a message for the user,
     * also if the attribute does not exist.
     *
     * @return void
     */
    public function testChangeAttributeEncryptedAnswersWithMessage()
    {
        $attributeName = $this->createAttributeName('TRUE', 'N');

        \Yii::app()->session['loginID'] = 1;
        ob_start();
        $this->runParticipantsAction('changeAttributeEncrypted', [
            'attribute_id' => $attributeName->attribute_id,
            'encrypted' => '1',
        ]);
        $response = json_decode(ob_get_clean(), true);

        $this->assertTrue($response['success']);
        $this->assertNotEmpty($response['message']);
        $this->assertArrayNotHasKey('debug', $response);
        $this->assertEquals('Y', \ParticipantAttributeName::model()->findByPk($attributeName->attribute_id)->encrypted);
        $this->assertTrue($attributeName->delete());

        ob_start();
        $this->runParticipantsAction('changeAttributeEncrypted', [
            'attribute_id' => $attributeName->attribute_id,
            'encrypted' => '0',
        ]);
        $response = json_decode(ob_get_clean(), true);

        $this->assertFalse($response['success']);
        $this->assertNotEmpty($response['message']);
    }

    /**
     * Users who may not manage the share of a participant get a no permission answer
     * when changing whether the share is editable.
     *
     * @return void
     */
    public function testChangeSharedEditableStatusWithoutPermission()
    {
        $participant = $this->createParticipant(1);
        $share = new \ParticipantShare();
        $share->participant_id = $participant->participant_id;
        $share->share_uid = self::$createOnlyUser->uid;
        $share->date_added = date('Y-m-d H:i:s');
        $share->can_edit = 0;
        $this->assertTrue($share->save());

        \Yii::app()->session['loginID'] = self::$readOnlyUser->uid;
        \Yii::app()->user->setId(self::$readOnlyUser->uid);
        $called = $this->runParticipantsAction('changeSharedEditableStatus', [
            'participant_id' => $participant->participant_id,
            'share_uid' => self::$createOnlyUser->uid,
            'can_edit' => '1',
        ]);

        $this->assertEquals('outputNoPermission', $called);
        $share = \ParticipantShare::model()->findByAttributes([
            'participant_id' => $participant->participant_id,
            'share_uid' => self::$createOnlyUser->uid,
        ]);
        $this->assertEquals(0, $share->can_edit);
        $this->assertTrue($share->delete());
        $this->assertTrue($participant->delete());
    }

    /**
     * The owner can delete a single share of a participant whose older participant ID has special characters.
     *
     * @return void
     */
    public function testDeleteSingleParticipantShareWithLegacyParticipantId()
    {
        $participantId = 'abc"\'<>';
        \Yii::app()->db->createCommand()->insert('{{participants}}', [
            'participant_id' => $participantId,
            'blacklisted' => 'N',
            'owner_uid' => self::$createOnlyUser->uid,
            'created_by' => self::$createOnlyUser->uid,
            'created' => date('Y-m-d H:i:s'),
        ]);
        $share = new \ParticipantShare();
        $share->participant_id = $participantId;
        $share->share_uid = self::$readOnlyUser->uid;
        $share->date_added = date('Y-m-d H:i:s');
        $share->can_edit = 0;
        $this->assertTrue($share->save());

        \Yii::app()->session['loginID'] = self::$createOnlyUser->uid;
        \Yii::app()->user->setId(self::$createOnlyUser->uid);
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        try {
            $called = $this->runParticipantsAction('deleteSingleParticipantShare', [
                'participantId' => $participantId,
                'shareUid' => (string) self::$readOnlyUser->uid,
            ]);

            $this->assertEquals('outputSuccess', $called);
            $this->assertNull(\ParticipantShare::model()->findByPk([
                'participant_id' => $participantId,
                'share_uid' => self::$readOnlyUser->uid,
            ]));
        } finally {
            $_SERVER['REQUEST_METHOD'] = $requestMethod;
            \ParticipantShare::model()->deleteAllByAttributes(['participant_id' => $participantId]);
            \Participant::model()->deleteByPk($participantId);
        }
    }

    /**
     * A new attribute can't get the name of a participants table column: the user gets an error and nothing is saved.
     *
     * @return void
     */
    public function testEditAttributeNameRefusesReservedName()
    {
        $attributeCount = \ParticipantAttributeName::model()->count();

        \Yii::app()->session['loginID'] = 1;
        $called = $this->runParticipantsAction('editAttributeName', [
            'oper' => 'new',
            'ParticipantAttributeName' => [
                'defaultname' => 'Email',
                'attribute_type' => 'TB',
                'encrypted' => '0',
                'visible' => '1',
            ],
            'ParticipantAttributeNameLanguages' => ['en' => 'Email'],
        ]);

        $this->assertEquals('outputError', $called);
        $this->assertEquals($attributeCount, \ParticipantAttributeName::model()->count());
    }

    /**
     * Core attributes can't be edited with editAttributeName, which would turn them into custom attributes.
     *
     * @return void
     */
    public function testEditAttributeNameRefusesCoreAttribute()
    {
        $coreAttribute = new \ParticipantAttributeName();
        $coreAttribute->setAttributes([
            'attribute_type' => 'TB',
            'defaultname' => 'test20955core',
            'visible' => 'TRUE',
            'encrypted' => 'N',
            'core_attribute' => 'Y',
        ], false);
        $this->assertTrue($coreAttribute->save(false), 'Saved core attribute');
        $attributeId = (int) $coreAttribute->attribute_id;

        \Yii::app()->session['loginID'] = 1;
        try {
            $called = $this->runParticipantsAction('editAttributeName', [
                'oper' => 'edit',
                'ParticipantAttributeName' => [
                    'attribute_id' => (string) $attributeId,
                    'defaultname' => 'test20955core',
                    'attribute_type' => 'TB',
                    'encrypted' => '1',
                    'visible' => '1',
                ],
            ]);

            $this->assertEquals('outputError', $called);
            $attribute = \ParticipantAttributeName::model()->findByPk($attributeId);
            $this->assertEquals('Y', $attribute->core_attribute);
            $this->assertEquals('N', $attribute->encrypted);
        } finally {
            \Yii::app()->db->createCommand()->delete(
                '{{participant_attribute_names}}',
                'attribute_id = :attribute_id',
                [':attribute_id' => $attributeId]
            );
        }
    }

    /**
     * Copying survey participants to the central database stops before creating anything when a new attribute
     * gets the name of a participants table column, and tells the user why.
     *
     * @return void
     */
    public function testAddToCentralRefusesReservedNewAttributeName()
    {
        // Keep the survey another test may have imported, tearDownAfterClass() deletes only the tracked one
        $previousSurvey = self::$testSurvey;
        $previousSurveyId = self::$surveyId;
        self::importSurvey(self::$surveysFolder . '/survey_archive_993688_participantBlacklist.lsa');
        $survey = self::$testSurvey;
        $attributeCount = \ParticipantAttributeName::model()->count();

        \Yii::app()->session['loginID'] = 1;
        try {
            ob_start();
            $this->runParticipantsAction('addToCentral', [
                'surveyid' => (string) self::$surveyId,
                'newarr' => ['attribute_1' => 'test20955ok', 'attribute_2' => 'Email'],
                'mapped' => [],
                'overwriteauto' => 'false',
                'overwriteman' => 'false',
                'createautomap' => 'false',
            ]);
            $output = ob_get_clean();

            $this->assertStringContainsString('alert-danger', $output);
            $this->assertStringContainsString('&quot;Email&quot;', $output);
            $this->assertEquals($attributeCount, \ParticipantAttributeName::model()->count());
        } finally {
            \Yii::app()->session['loginID'] = 1;
            $this->assertTrue($survey->delete(), 'Deleted the imported survey');
            self::$testSurvey = $previousSurvey;
            self::$surveyId = $previousSurveyId;
        }
    }

    /**
     * A translation with an invalid language code is refused and nothing is saved.
     *
     * @return void
     */
    public function testEditAttributeNameRefusesInvalidLanguage()
    {
        $attributeCount = \ParticipantAttributeName::model()->count();

        \Yii::app()->session['loginID'] = 1;
        $called = $this->runParticipantsAction('editAttributeName', [
            'oper' => 'new',
            'ParticipantAttributeName' => [
                'defaultname' => 'test20980',
                'attribute_type' => 'TB',
                'encrypted' => '0',
                'visible' => '1',
            ],
            'ParticipantAttributeNameLanguages' => ['en' => 'Test', '<b>"x"</b> & y' => 'Test'],
        ]);

        $this->assertEquals('outputError', $called);
        $this->assertEquals($attributeCount, \ParticipantAttributeName::model()->count());
    }

    /**
     * An interface language LimeSurvey has no language data for can be used for new attributes.
     *
     * @dataProvider unlistedLanguageProvider
     * @param string $code
     * @return void
     */
    public function testUnlistedInterfaceLanguageCanBeUsedForNewAttributes($code)
    {
        $adminLanguage = \Yii::app()->session['adminlang'];
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->session['adminlang'] = $code;
        $attributeIds = [];
        try {
            $called = $this->runParticipantsAction('editAttributeName', [
                'oper' => 'new',
                'ParticipantAttributeName' => [
                    'defaultname' => 'test20980modal',
                    'attribute_type' => 'TB',
                    'encrypted' => '0',
                    'visible' => '1',
                ],
                'ParticipantAttributeNameLanguages' => [$code => 'Test'],
            ]);
            $attribute = \ParticipantAttributeName::model()->findByAttributes(['defaultname' => 'test20980modal']);
            $this->assertEquals('outputSuccess', $called);
            $this->assertNotNull($attribute);
            $attributeIds[] = $attribute->attribute_id;

            $attributeIds[] = \ParticipantAttributeName::model()->storeAttributeCSV([
                'attribute_type' => 'TB',
                'defaultname' => 'test20980csv',
                'visible' => 'FALSE',
            ]);
            $service = new \LimeSurvey\Models\Services\ParticipantAttributeService(
                new \ParticipantAttributeName(),
                new \ParticipantAttributeNameLang(),
                new \ParticipantAttributeValue()
            );
            $attributeIds[] = $service->saveParticipantAttribute(['type' => 'TB', 'encrypted' => 'N'], 'test20980copy');

            foreach ($attributeIds as $attributeId) {
                $this->assertNotNull(
                    \ParticipantAttributeNameLang::model()->findByPk(['attribute_id' => $attributeId, 'lang' => $code])
                );
            }
        } finally {
            \Yii::app()->session['adminlang'] = $adminLanguage;
            foreach (['test20980modal', 'test20980csv', 'test20980copy'] as $name) {
                foreach (\ParticipantAttributeName::model()->findAllByAttributes(['defaultname' => $name]) as $attribute) {
                    \ParticipantAttributeNameLang::model()->deleteAllByAttributes(['attribute_id' => $attribute->attribute_id]);
                    $attribute->delete();
                }
            }
        }
    }

    /**
     * Well-formed language codes that are not in getLanguageData().
     *
     * @return array<string, string[]>
     */
    public static function unlistedLanguageProvider()
    {
        return [
            'shipped translation' => ['ga'],
            'code with region' => ['en-US'],
        ];
    }

    /**
     * The deprecated saveAttribute action refuses an invalid language code before saving anything.
     *
     * @dataProvider invalidLanguagePostProvider
     * @param array<string, mixed> $post
     * @return void
     */
    public function testSaveAttributeRefusesInvalidLanguage(array $post)
    {
        $attributeName = $this->createAttributeName('TRUE', 'N');
        $controller = \Yii::app()->getController();
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->setController(new class ('admin') extends \CController {
            /**
             * Ends the action like the real redirect, without sending anything.
             *
             * @param string|array $url Ignored
             * @param bool $terminate Ignored
             * @param int $statusCode Ignored
             * @return void
             * @throws \CHttpException Always
             */
            public function redirect($url, $terminate = true, $statusCode = 302)
            {
                throw new \CHttpException(302);
            }
        });
        $_GET['aid'] = $attributeName->attribute_id;
        try {
            $this->runParticipantsAction('saveAttribute', $post + [
                'attribute_type' => 'TB',
                'defaultname' => 'test20980changed',
                'visible' => 'TRUE',
            ]);

            $attribute = \ParticipantAttributeName::model()->findByPk($attributeName->attribute_id);
            $this->assertEquals('switch_test', $attribute->defaultname);
            $this->assertCount(0, $attribute->participant_attribute_names_lang);
        } finally {
            unset($_GET['aid']);
            \Yii::app()->setController($controller);
            \ParticipantAttributeNameLang::model()->deleteAllByAttributes(['attribute_id' => $attributeName->attribute_id]);
            $attributeName->delete();
        }
    }

    /**
     * The two ways to submit a translation to the saveAttribute action.
     *
     * @return array<string, array>
     */
    public static function invalidLanguagePostProvider()
    {
        return [
            'lang' => [['lang' => ['<b>x</b>' => 'Test']]],
            'langdata' => [['langdata' => '<b>x</b>', 'attname' => 'Test']],
        ];
    }

    /**
     * An invalid language code that is already stored is encoded in the attribute modal, and submitting
     * the fields of the modal saves the attribute.
     *
     * @dataProvider storedInvalidLanguageProvider
     * @param string $code
     * @param string $encodedCode
     * @return void
     */
    public function testStoredInvalidLanguageIsEncodedInAttributeModal($code, $encodedCode)
    {
        $attributeName = $this->createAttributeName('TRUE', 'N');
        $attributeId = $attributeName->attribute_id;
        foreach ([$code, 'pap-CW'] as $lang) {
            \Yii::app()->db->createCommand()->insert('{{participant_attribute_names_lang}}', [
                'attribute_id' => $attributeId,
                'attribute_name' => 'Test',
                'lang' => $lang,
            ]);
        }

        \Yii::app()->session['loginID'] = 1;
        try {
            $called = $this->runParticipantsAction('openEditAttributeNames', ['attribute_id' => $attributeId], $html);

            $this->assertEquals('output', $called);
            $this->assertStringContainsString('data-lang="' . $encodedCode . '"', $html);
            $this->assertStringNotContainsString('<b>', $html);
            $this->assertStringNotContainsString('&amp;amp;', $html);

            // Submit the language fields like a browser, so PHP parses their names
            $document = new \DOMDocument();
            @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
            $fields = [];
            foreach ((new \DOMXPath($document))->query('//*[@id="languagesList"]/*[@data-lang]//input') as $input) {
                $value = $input->getAttribute('type') === 'hidden' ? $input->getAttribute('value') : 'Renamed';
                $fields[] = urlencode($input->getAttribute('name')) . '=' . urlencode($value);
            }
            parse_str(implode('&', $fields), $post);
            $called = $this->runParticipantsAction('editAttributeName', $post + [
                'oper' => 'edit',
                'ParticipantAttributeName' => [
                    'attribute_id' => (string) $attributeId,
                    'defaultname' => 'switch_test',
                    'attribute_type' => 'TB',
                    'encrypted' => '0',
                    'visible' => '1',
                ],
            ]);

            $this->assertEquals('outputSuccess', $called);
            $this->assertEquals(2, \ParticipantAttributeNameLang::model()->countByAttributes(['attribute_id' => $attributeId]));
            $translation = \ParticipantAttributeNameLang::model()->findByPk(['attribute_id' => $attributeId, 'lang' => $code]);
            $this->assertEquals('Renamed', $translation->attribute_name);
        } finally {
            \ParticipantAttributeNameLang::model()->deleteAllByAttributes(['attribute_id' => $attributeId]);
            $attributeName->delete();
        }
    }

    /**
     * Stored language codes that are not valid, and how they look HTML-encoded.
     *
     * @return array<string, string[]>
     */
    public static function storedInvalidLanguageProvider()
    {
        return [
            'special characters' => ['<b>"x"</b> & y', '&lt;b&gt;&quot;x&quot;&lt;/b&gt; &amp; y'],
            'bracket' => ['a]b', 'a]b'],
            'empty' => ['', ''],
        ];
    }

    /**
     * Creates a custom central participant attribute.
     *
     * @param string $visible 'TRUE' or 'FALSE'
     * @param string $encrypted 'Y' or 'N'
     * @return \ParticipantAttributeName
     */
    private function createAttributeName($visible, $encrypted)
    {
        $attributeName = new \ParticipantAttributeName();
        $attributeName->attribute_type = 'TB';
        $attributeName->defaultname = 'switch_test';
        $attributeName->visible = $visible;
        $attributeName->encrypted = $encrypted;
        $attributeName->core_attribute = 'N';
        $this->assertTrue($attributeName->save(), 'Saved attribute');
        return $attributeName;
    }

    /**
     * Creates a central participant.
     *
     * @param integer $ownerUid
     * @return \Participant
     */
    private function createParticipant($ownerUid)
    {
        $participant = new \Participant();
        $participant->participant_id = $participant->genUuid();
        $participant->blacklisted = 'N';
        $participant->owner_uid = $ownerUid;
        $participant->created_by = $ownerUid;
        $this->assertTrue($participant->save(), 'Saved participant');
        return $participant;
    }

    /**
     * Runs a ParticipantsAction method with the given POST data.
     *
     * @param string $action Name of the ParticipantsAction method
     * @param array<string, mixed> $post
     * @param string|null $output Set to the message passed to AjaxHelper::output(), if it was called
     * @return string|null Name of the called AjaxHelper output method
     */
    private function runParticipantsAction($action, array $post, &$output = null)
    {
        \Yii::import('application.controllers.admin.ParticipantsAction', true);
        \Yii::import('application.helpers.admin.ajax_helper', true);

        $dummyAjaxHelper = new class () extends \ls\ajax\AjaxHelper
        {
            public static $called = null;
            public static $output = null;
            public static function output($msg)
            {
                self::$called = 'output';
                self::$output = $msg;
            }
            public static function outputSuccess($msg)
            {
                self::$called = 'outputSuccess';
            }
            public static function outputNoPermission()
            {
                // Like the real AjaxHelper, end the request here
                self::$called = 'outputNoPermission';
                throw new \CHttpException(403);
            }
            public static function outputError($msg, $code = 0)
            {
                self::$called = 'outputError';
            }
        };
        $dummyAjaxHelper::$called = null;
        $dummyAjaxHelper::$output = null;

        \Yii::import('application.controllers.AdminController', true);
        $participantController = new \ParticipantsAction(new \AdminController('admin'), 'participants');
        $participantController->setAjaxHelper($dummyAjaxHelper);

        $_POST = $post;
        try {
            $participantController->$action();
        } catch (\CHttpException $e) {
            // Thrown by the dummy outputNoPermission()
        } finally {
            $_POST = [];
        }

        $output = $dummyAjaxHelper::$output;
        return $dummyAjaxHelper::$called;
    }

    /**
     * @group pp
     */
    public function testUpdateEncryption()
    {
        \Yii::import('application.controllers.admin.ParticipantsAction', true);
        \Yii::import('application.helpers.admin.ajax_helper', true);
        \Yii::app()->session['loginID'] = 1;

        /** @var participantsaction */
        $participantController = new \ParticipantsAction('dummy');

        // TODO: Use PHPUnit dataset instead? https://phpunit.de/manual/6.5/en/database.html
        $attrName = new \ParticipantAttributeName();
        $attrName->attribute_type = 'TB';
        $attrName->defaultname    = 'encrypted';
        $attrName->visible        = 'TRUE';
        $attrName->encrypted      = 'Y';
        $attrName->core_attribute = 'N';
        $this->assertTrue($attrName->save());

        $attrName2 = new \ParticipantAttributeName();
        $attrName2->attribute_type = 'TB';
        $attrName2->defaultname    = 'not_ecrypted';
        $attrName2->visible        = 'TRUE';
        $attrName2->encrypted      = 'N';
        $attrName2->core_attribute = 'N';
        $this->assertTrue($attrName2->save());

        $part = new \Participant();
        $part->participant_id = $part->genUuid();
        $part->blacklisted = 'N';
        $part->owner_uid   = 1;
        $part->created_by  = 1;
        $this->assertTrue($part->save(), 'Saved participant');

        /** @var array<string, string> */
        $data = [
            'participant_id' => $part->participant_id,
            'firstname' => '',
            'lastname' => '',
            'email' => '',
            'language' => '',
            'blacklisted' => 'N',
            'owner_uid' => '1'
        ];

        /** @var array<string, string> */
        $extraAttributes = [
            'ea_' . $attrName->attribute_id => 'Some encrypted value',
            'ea_' . $attrName2->attribute_id => 'Some value'
        ];

        /** @var AjaxHelper */
        $dummyAjaxHelper = new class() extends \ls\ajax\AjaxHelper
        {
            public static $called = null;
            public static function outputSuccess($msg)
            {
                self::$called = 'outputSuccess';
            }
            public static function outputNoPermission()
            {
                self::$called = 'outputNoPermission';
            }
            public static function outputError($msg, $code = 0)
            {
                self::$called = 'outputError';
            }
        };

        // Inject our dummy AjaxHelper into the controller.
        $participantController->setAjaxHelper($dummyAjaxHelper);

        // Thanks to dummy AjaxHelper, this will not die.
        $participantController->updateParticipant($data, $extraAttributes);

        $this->assertEquals('outputSuccess', $dummyAjaxHelper::$called);

        $attrValue = \ParticipantAttribute::model()->findByAttributes(
            [
                'participant_id' => $part->participant_id,
                'attribute_id'   => $attrName->attribute_id
            ]
        );

        $this->assertNotEmpty($attrValue);
        // Not equal, because it is encrypted.
        $this->assertNotEquals('Some encrypted value', $attrValue->value);

        $attrValue2 = \ParticipantAttribute::model()->findByAttributes(
            [
                'participant_id' => $part->participant_id,
                'attribute_id'   => $attrName2->attribute_id
            ]
        );

        $this->assertNotEmpty($attrValue2);
        // Equal, because it is NOT encrypted.
        $this->assertEquals('Some value', $attrValue2->value);

        $this->assertTrue($attrName->delete());
        $this->assertTrue($attrName2->delete());
        $this->assertTrue($attrValue->delete());
        $this->assertTrue($attrValue2->delete());
        $this->assertTrue($part->delete());
    }
}
