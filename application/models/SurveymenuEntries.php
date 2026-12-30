<?php

/**
 * This is the model class for table "{{surveymenu_entries}}".
 *
 * The following are the available columns in table '{{surveymenu_entries}}':
 * @property integer $id
 * @property integer $menu_id
 * @property integer $user_id
 * @property integer $ordering
 * @property string $title
 * @property string $name
 * @property string $menu_title
 * @property string $menu_description
 * @property string $menu_icon
 * @property string $menu_class
 * @property string $menu_link
 * @property string $action
 * @property string $template
 * @property string $partial
 * @property string $language
 * @property string $permission
 * @property string $permission_grade
 * @property string $classes
 * @property string $data
 * @property string $getdatamethod
 * @property string $changed_at
 * @property integer $changed_by
 * @property string $created_at
 * @property integer $created_by
 * @property integer $active
 *
 * The following are the available model relations:
 * @property Surveymenu $menu
 */
class SurveymenuEntries extends LSActiveRecord
{
    /**
     * @return string the associated database table name
     */
    public function tableName()
    {
        return '{{surveymenu_entries}}';
    }

    /**
     * @return array validation rules for model attributes.
     */
    public function rules()
    {
        // NOTE: you should only define rules for those attributes that
        // will receive user inputs.
        return array(
            array('title, menu_title, changed_at', 'required'),
            array('menu_id', 'required'),
            array('menu_id, user_id, ordering, changed_by, created_by', 'numerical', 'integerOnly' => true),
            array('menu_icon_type', 'in', 'range' => array_keys($this->getMenuIconTypeOptions()), 'allowEmpty' => true),
            array('name, title, menu_title', 'length', 'max' => 168),
            array('menu_icon, menu_class, menu_link, action, template, partial, permission, permission_grade, classes, getdatamethod', 'length', 'max' => 192),
            array('language', 'length', 'max' => 32),
            // Entries added by code (plugins) can use their own permission
            array('permission', 'validatePermission', 'except' => 'addByCode'),
            array('permission_grade', 'in', 'range' => array_keys(Permission::getPermissionGradeList()), 'allowEmpty' => true),
            array('name', 'unique'),
            array('name, menu_description, language, data, created_at', 'safe'),
            array('menu_link', 'validateMenuLinkScheme'),
            // The following rule is used by search().
            // @todo Please remove those attributes that should not be searched.
            array('id, menu_id, user_id, ordering, title, name, menu_title, menu_description, menu_icon, menu_icon_type, menu_class, menu_link, action, template, partial, language, permission, permission_grade, classes, data, getdatamethod, changed_at, changed_by, created_at, created_by', 'safe', 'on' => 'search'),
        );
    }

    /**
     * @return array relational rules.
     */
    public function relations()
    {
        // NOTE: you may need to adjust the relation name and the related
        // class name for the relations automatically generated below.
        return array(
            'menu' => array(self::BELONGS_TO, 'Surveymenu', 'menu_id', 'together' => true),
            'user' => array(self::BELONGS_TO, 'User', 'user_id'),
        );
    }

    /**
     * Validates that a new or changed link doesn't use a blocked scheme.
     * Links with a scheme that can run code (javascript:, data:, …) are refused, the side menu would put them in a href.
     * Other schemes (https:, slack:, …) and routes are allowed.
     * An unchanged link is kept, so saving another field or reordering the entries still works,
     * the side menu never uses such a stored link as is.
     * @param string $attribute the name of the attribute to validate
     * @return void
     */
    public function validateMenuLinkScheme($attribute)
    {
        if (!$this->isAttributeModifiedFromStored($attribute)) {
            return;
        }
        // Browsers ignore leading spaces and control characters, and tabs or line breaks inside the scheme
        $link = preg_replace('/[\t\n\r]/', '', ltrim((string)$this->$attribute, "\x00..\x20"));
        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $link, $matches) && in_array(strtolower($matches[1]), SurveymenuEntryData::BLOCKED_LINK_SCHEMES)) {
            $this->addError($attribute, Yii::t('yii', '{attribute} is not a valid URL.', array('{attribute}' => $this->getAttributeLabel($attribute))));
        }
    }

    /**
     * Adds a menu entry to a survey menu, e.g. for a plugin.
     * When the entry can't be saved (e.g. a link with a scheme that is not allowed), the validation errors are logged.
     * @param integer $menuId the ID of the survey menu
     * @param array $menuEntryArray the settings of the entry: name, title, menu_title, menu_description, menu_icon,
     *   menu_icon_type, menu_link, linkExternal, hideOnSurveyState, manualParams, addSurveyId, addQuestionGroupId,
     *   addQuestionId, and optionally permission, permission_grade and pjaxed
     * @return integer|null the ID of the new entry, null when it was not saved
     */
    public static function staticAddMenuEntry($menuId, $menuEntryArray)
    {
        $oSurveymenuEntries = new SurveymenuEntries('addByCode');

        $oSurveymenuEntries->menu_id = $menuId;

        $oSurveymenuEntries->name = $menuEntryArray['name'];
        $oSurveymenuEntries->title = $menuEntryArray['title'];
        $oSurveymenuEntries->menu_title = $menuEntryArray['menu_title'];
        $oSurveymenuEntries->menu_description = $menuEntryArray['menu_description'];
        $oSurveymenuEntries->menu_icon = $menuEntryArray['menu_icon'];
        $oSurveymenuEntries->menu_icon_type = $menuEntryArray['menu_icon_type'];
        $oSurveymenuEntries->menu_link = $menuEntryArray['menu_link'];

        //permissions [optional]
        $oSurveymenuEntries->permission = $menuEntryArray['permission'] ?? '';
        $oSurveymenuEntries->permission_grade = $menuEntryArray['permission_grade'] ?? '';



        //set data
        $oMenuEntryData = new SurveymenuEntryData();
        $oMenuEntryData->linkExternal = $menuEntryArray['linkExternal'];
        $oMenuEntryData->isActive = $menuEntryArray['hideOnSurveyState'] == 'active' ? true : ($menuEntryArray['hideOnSurveyState'] == 'inactive' ? false : null);


        if (is_array($menuEntryArray['manualParams'])) {
            $oMenuEntryData->linkData = $menuEntryArray['manualParams'];
        } elseif ($menuEntryArray['manualParams'] != '') {
            $oMenuEntryData->linkData = json_decode((string) $menuEntryArray['manualParams'], true);
        }

        //pjax optional
        $oMenuEntryData->pjaxed = $menuEntryArray['pjaxed'] ?? true;
        $oSurveymenuEntries->data = $oMenuEntryData->createOptionJson($menuEntryArray['addSurveyId'], $menuEntryArray['addQuestionGroupId'], $menuEntryArray['addQuestionId']);

        $oSurveymenuEntries->changed_at = date('Y-m-d H:i:s');
        $oSurveymenuEntries->changed_by = Yii::app()->user->getId();
        $oSurveymenuEntries->created_at = date('Y-m-d H:i:s');
        $oSurveymenuEntries->created_by = Yii::app()->user->getId();

        if (!$oSurveymenuEntries->save()) {
            Yii::log(
                sprintf(
                    'Survey menu entry "%s" was not added: %s',
                    $oSurveymenuEntries->name,
                    json_encode($oSurveymenuEntries->getErrors())
                ),
                CLogger::LEVEL_ERROR,
                'application.model.SurveymenuEntries'
            );
        }
        return $oSurveymenuEntries->getPrimaryKey();
    }

    /**
     * Validates that a new or changed permission is in the existing list.
     * An unchanged permission is kept, so entries with a permission of their own (added by a plugin) can still be updated.
     * @param string $attribute
     * @return void
     */
    public function validatePermission($attribute)
    {
        if (empty($this->$attribute) || !$this->isAttributeModifiedFromStored($attribute)) {
            return;
        }
        if (!array_key_exists($this->$attribute, Permission::getPermissionList())) {
            $this->addError($attribute, Yii::t('yii', '{attribute} is not in the list.', array('{attribute}' => $this->getAttributeLabel($attribute))));
        }
    }

    /**
     * Checks whether the current user has the permission required by this menu entry.
     * A global permission is checked globally, any other one on the given survey.
     * Entries without a permission are always allowed. The theme options entry
     * also accepts the global theme update permission, as its page does.
     *
     * @param int|null $iSurveyId Survey to check a survey permission on; without it, survey permissions are not checked
     * @return bool Whether the current user may see the entry.
     */
    public function userHasPermission($iSurveyId = null)
    {
        if (empty($this->permission) || empty($this->permission_grade)) {
            return true;
        }
        if (
            $this->name === 'theme_options'
            && Permission::model()->hasGlobalPermission('templates', 'update')
        ) {
            return true;
        }
        if (array_key_exists($this->permission, Permission::getGlobalBasePermissions())) {
            return Permission::model()->hasGlobalPermission($this->permission, $this->permission_grade);
        }
        if ($iSurveyId !== null) {
            return Permission::model()->hasSurveyPermission($iSurveyId, $this->permission, $this->permission_grade);
        }
        return true;
    }

    public function reorder()
    {

        $menusWithEntries = SurveymenuEntries::model()->findAll(array(
            'select' => 't.menu_id',
            'distinct' => true,
        ));
        foreach ($menusWithEntries as $key => $menuWithEntry) {
            self::reorderMenu($menuWithEntry->menu_id);
        }
    }

    public static function reorderMenu($menuId)
    {
        $criteriaItems = new CDbCriteria();
        $criteriaItems->compare('menu_id', (int) $menuId, false);
        $criteriaItems->order = 't.ordering ASC';
        $menuEntriesInMenu = SurveymenuEntries::model()->findAll($criteriaItems);

        $statistics =
        Yii::app()->db->createCommand()->select('MIN(ordering) as loworder, MAX(ordering) as highorder, COUNT(id) as count')
                ->from('{{surveymenu_entries}}')
                ->where('menu_id = :menu_id', ['menu_id' => (int) $menuId])
                ->queryRow();
        if (($statistics['loworder'] != 1) || ($statistics['highorder'] != $statistics['count'])) {
            $current = 1;
            foreach ($menuEntriesInMenu as $menuEntry) {
                $menuEntry->ordering = $current;
                $menuEntry->save();
                $current++;
            }
        }
    }

    public function onAfterSave($event)
    {
        $criteria = new CDbCriteria();

        $criteria->addCondition(['menu_id = :menu_id']);
        $criteria->addCondition(['ordering = :ordering']);
        $criteria->addCondition(['id!=:id']);
        $criteria->params = ['menu_id' => (int) $this->menu_id, 'ordering' => (int) $this->ordering, 'id' => (int) $this->id];
        $criteria->limit = 1;

        $collidingMenuEntry = SurveymenuEntries::model()->find($criteria);
        if ($collidingMenuEntry != null) {
            $collidingMenuEntry->ordering = (((int) $collidingMenuEntry->ordering) + 1);
            $collidingMenuEntry->save();
        }
        return parent::onAfterSave($event);
    }

    /**
     * Return attribute labels.
     * @return array customized attribute labels (name=>label)
     */
    public function attributeLabels()
    {
        return array(
            'id' => gT('ID'),
            'menu_id' => gT('Menu'),
            'user_id' => gT('User'),
            'ordering' => gT('Order'),
            'title' => gT('Title'),
            'name' => gT('Name'),
            'menu_title' => gT('Menu title'),
            'menu_description' => gT('Menu name'),
            'menu_icon' => gT('Menu icon'),
            'menu_icon_type' => gT('Menu icon type'),
            'menu_class' => gT('Menu class'),
            'menu_link' => gT('Menu link'),
            'action' => gT('Action'),
            'template' => gT('Template'),
            'partial' => gT('Partial'),
            'language' => gT('Language'),
            'permission' => gT('Permission'),
            'permission_grade' => gT('Permission level'),
            'classes' => gT('Classes'),
            'data' => gT('Data'),
            'getdatamethod' => gT('GET data method'),
            'changed_at' => gT('Modified on'),
            'changed_by' => gT('Modified by'),
            'created_at' => gT('Created on'),
            'created_by' => gT('Created by'),
            'buttons' => gT('Action'),
            'showincollapse' => gT('Show in collapse'),
        );
    }

    /**
     * Return combined menu link.
     * @param $data
     **/
    public static function returnCombinedMenuLink($data)
    {
        if ($data->menu_link) {
            return CHtml::encode($data->menu_link);
        } else {
            return gT('Action: ') . CHtml::encode($data->action) . ', <br/>'
            . gT('Template: ') . CHtml::encode($data->template) . ', <br/>'
            . gT('Partial: ') . CHtml::encode($data->partial);
        }
    }

    /**
     * Return the permission and the permission level, as the labels of the form
     * @param $data
     **/
    public static function returnPermission($data)
    {
        if (!$data->permission) {
            return '';
        }
        $aPermissions = Permission::getPermissionList();
        $aGrades = Permission::getPermissionGradeList();
        return ($aPermissions[$data->permission] ?? CHtml::encode($data->permission))
            . '<br/> => ' . ($aGrades[$data->permission_grade] ?? CHtml::encode($data->permission_grade));
    }

    /**
     * Returns the HTML of the menu icon of a menu entry, with the icon name as its accessible name.
     * @param SurveymenuEntries $data the menu entry
     * @return string the icon HTML, empty if the entry has no icon type
     **/
    public static function returnMenuIcon($data)
    {
        switch ($data->menu_icon_type) {
            case 'fontawesome':
                return "<i class='fa fa-" . CHtml::encode($data->menu_icon) . "' role='img' aria-label='" . CHtml::encode($data->menu_icon) . "'></i>";
            case 'image':
                // The alternative text names the icon (file name without path, extension, query and fragment), like the icon name of the font icons
                $imagePath = parse_url((string) $data->menu_icon, PHP_URL_PATH);
                $imageName = pathinfo(is_string($imagePath) ? $imagePath : (string) $data->menu_icon, PATHINFO_FILENAME);
                return '<img width="60px" src="' . CHtml::encode($data->menu_icon) . '" alt="' . CHtml::encode($imageName) . '" />';
            case 'remix':
                return "<i class='icon " . CHtml::encode($data->menu_icon) . "' role='img' aria-label='" . CHtml::encode($data->menu_icon) . "'></i>";
            case '':
                return "";
            default:
                /* No way except old issue or DB update manually since menu_icon_type is restricted */
                return CHtml::encode($data->menu_icon_type) . '|' . CHtml::encode($data->menu_icon);
        }
    }

    /**
     * Get menu id options
     **/
    public function getMenuIdOptions()
    {
        $criteria = new CDbCriteria();
        if (Yii::app()->getConfig('demoMode') || !Permission::model()->hasGlobalPermission('superadmin', 'read')) {
            $criteria->compare('id', '<> 0');
            $criteria->compare('id', '<> 1');
        }
        $oSurveymenus = Surveymenu::model()->findAll($criteria);
        $options = [];
        foreach ($oSurveymenus as $oSurveymenu) {
            $options["" . $oSurveymenu->id] = $oSurveymenu->title;
        }
        return $options;
    }

    /**
     * Get user id options
     **/
    public function getUserIdOptions()
    {
        $oUsers = User::model()->findAll();
        $options = [
            null => gT('All users')
        ];
        foreach ($oUsers as $oUser) {
            //$options[] = "<option value='".$oSurveymenu->id."'>".$oSurveymenu->title."</option>";
            $options[$oUser->uid] = $oUser->full_name;
        }
        //return join('\n',$options);
        return $options;
    }

    /**
     * Get user options
     * @return array
     **/
    public function getUserOptions()
    {
        $oUsers = User::model()->findAll();
        $options = [];
        foreach ($oUsers as $oUser) {
            $options[$oUser->uid] = $oUser->full_name;
        }
        return $options;
    }

    /**
     * Get menu icon type options
     * @return array
     **/
    public function getMenuIconTypeOptions()
    {
        return [
            'remix'         => gT('Remix icon'), // In fact any class name here : can be `fa fa-address-book text-danger h1` for example
            'fontawesome'   => gT('Fontawesome icon'),
            'image'         => gT('Image'),
        ];
    }

    /**
     * Returns buttons for gridview
     **/
    public function getButtons()
    {
        $permission_settings_update = Permission::model()->hasGlobalPermission('settings', 'update');
        $dropdownItems = [];
        $dropdownItems[] = [
            'title'            => gT('Edit this survey menu entry'),
            'linkClass'        => 'action_surveymenuEntries_editModal',
            'linkAttributes'   => [
                'data-menuentryid' => $this->id,
            ],
            /* @todo : allow managing via open in new tab */
            //'url'              => App()->urlManager->createUrl('/admin/menuentries', ['sa' => 'getsurveymenuentryform', 'menuentryid' => $this->id]),
            'iconClass'        => 'ri-pencil-fill',
            'enabledCondition' => $permission_settings_update
        ];
        $dropdownItems[] = [
            'title'            => gT('Delete this survey menu entry'),
            'linkClass'        => 'action_surveymenuEntries_deleteModal',
            'linkAttributes'   => [
                'data-menuentryid' => $this->id,
            ],
            'iconClass'        => 'ri-delete-bin-fill text-danger',
            'enabledCondition' => $permission_settings_update && $this->created_by != 0
        ];
        return App()->getController()->widget('ext.admin.grid.GridActionsWidget.GridActionsWidget', ['dropdownItems' => $dropdownItems], true);
    }

    /**
     * Returns columns for gridview
     * @return array
     */
    public function getColumns()
    {
        $cols = [
            [
                'class'               => 'CCheckBoxColumn',
                'selectableRows'      => 2,
                'name'                => 'id',
                'checkBoxHtmlOptions' => ['name' => 'id[]', 'class' => 'massiveActionsCheckbox action_selectthisentry'],
                'headerHtmlOptions'   => ['class' => 'ls-sticky-column'],
                'filterHtmlOptions'   => ['class' => 'ls-sticky-column'],
                'htmlOptions'         => ['class' => 'ls-sticky-column'],
            ],
            [
                'name' => 'title',
                'type' => 'text'
            ],
            [
                'name' => 'name',
            ],
            [
                'name' => 'ordering',
            ],
            [
                'name' => 'menu_title',
            ],
            [
                'name' => 'menu_description',
            ],
            [
                'name'   => 'menu_icon',
                'value'  => 'SurveymenuEntries::returnMenuIcon($data)',
                'type'   => 'raw',
                'filter' => false,
            ],
            [
                'name'  => 'menu_link',
                'value' => 'SurveymenuEntries::returnCombinedMenuLink($data)',
                'type'  => 'raw'
            ],
            [
                'name' => 'language',
            ],
            [
                'name'  => 'permission',
                'value' => 'SurveymenuEntries::returnPermission($data)',
                'type'  => 'raw'
            ],
            [
                'name'              => 'classes',
                'htmlOptions'       => ['style' => 'white-space: prewrap;'],
                'headerHtmlOptions' => ['style' => 'white-space: prewrap;'],
            ],
            [
                'name'   => 'menu_id',
                'value'  => '($data->menu ? $data->menu->title : "")." (".$data->menu_id.")"',
                'filter' => $this->getMenuIdOptions()
            ],
            [
                'name'   => 'user_id',
                'value'  => '$data->user_id ? CHtml::encode($data->user->full_name) : "<i class=\'ri-subtract-fill\' role=\'img\' aria-label=\'" . gT("None") . "\'></i>"',
                'type'   => 'raw',
                'filter' => $this->getUserOptions()
            ],
            [
                "name"              => 'buttons',
                "type"              => 'raw',
                "filter"            => false,
                'headerHtmlOptions' => ['class' => 'ls-sticky-column'],
                'filterHtmlOptions' => ['class' => 'ls-sticky-column'],
                'htmlOptions'       => ['class' => 'ls-sticky-column']
            ],
        ];

        return $cols;
    }

    /**
     * @return array
     */
    public function getShortListColumns()
    {
        $cols = array(
            array(
            'name' => 'id',
            ),
            array(
                'name' => 'title',
                'type' => 'text'
            ),
            array(
                'name' => 'name',
            ),
            array(
                'name' => 'ordering',
            ),
            array(
                'header' => gT('Menu'),
                'value' => 'CHtml::tag("a", array("class" => $data->menu_class, "title" => $data->menu_description, "data-bs-toggle" => "tooltip"), '
                . 'SurveymenuEntries::returnMenuIcon($data) . " " . CHtml::encode($data->menu_title))',
                'type' => 'raw'
            ),
            array(
                'name' => 'menu_link',
                'value' => 'SurveymenuEntries::returnCombinedMenuLink($data)',
                'type' => 'raw'
            ),
            array(
                'name' => 'language',
            ),
            array(
                'name' => 'permission',
                'value' => 'SurveymenuEntries::returnPermission($data)',
                'type' => 'raw'
            ),
            array(
                'name' => 'menu_id',
                'value' => '$data->menu ? $data->menu->title : ""',
            )
        );

        return $cols;
    }
    /**
     * Retrieves a list of models based on the current search/filter conditions.
     *
     * Typical usecase:
     * - Initialize the model fields with values from filter form.
     * - Execute this method to get CActiveDataProvider instance which will filter
     * models according to data in model fields.
     * - Pass data provider to CGridView, CListView or any similar widget.
     *
     * @return CActiveDataProvider the data provider that can return the models
     * based on the search/filter conditions.
     */
    public function search()
    {
        // @todo Please modify the following code to remove attributes that should not be searched.

        $criteria = new LSDbCriteria();

        //Don't show main menu when not superadmin
        if (Yii::app()->getConfig('demoMode') || !Permission::model()->hasGlobalPermission('superadmin', 'read')) {
            $criteria->compare('menu_id', '<> 1');
            $criteria->compare('menu_id', '<> 2');
        }

        $criteria->compare('id', $this->id);
        $criteria->compare('menu_id', $this->menu_id);
        $criteria->compare('user_id', $this->user_id);
        $criteria->compare('ordering', $this->ordering);
        $criteria->compare('title', $this->title, true);
        $criteria->compare('name', $this->name, true);
        $criteria->compare('menu_title', $this->menu_title, true);
        $criteria->compare('menu_description', $this->menu_description, true);
        $criteria->compare('menu_icon', $this->menu_icon, true);
        $criteria->compare('menu_class', $this->menu_class, true);
        $criteria->compare('menu_link', $this->menu_link, true);
        $criteria->compare('action', $this->action, true);
        $criteria->compare('template', $this->template, true);
        $criteria->compare('partial', $this->partial, true);
        $criteria->compare('language', $this->language, true);
        $criteria->compare('permission', $this->permission, true);
        $criteria->compare('permission_grade', $this->permission_grade, true);
        $criteria->compare('classes', $this->classes, true);
        $criteria->compare('data', $this->data, true);
        $criteria->compare('getdatamethod', $this->getdatamethod, true);
        $criteria->compare('changed_at', $this->changed_at, true);
        $criteria->compare('changed_by', $this->changed_by);
        $criteria->compare('created_at', $this->created_at, true);
        $criteria->compare('created_by', $this->created_by);

        $pageSize = Yii::app()->user->getState('pageSize', Yii::app()->params['defaultPageSize']);

        return new CActiveDataProvider($this, array(
            'criteria' => $criteria,
            'sort' => array(
                'defaultOrder' => 't.menu_id ASC, t.ordering ASC',
            ),
            'pagination' => array(
                'pageSize' => $pageSize
            )
        ));
    }

    /**
     * Method to restore the default surveymenu entries
     * This method will fail if the surveymenus have been tempered, or wrongly set
     *
     * @return boolean
     */
    public function restoreDefaults()
    {

        $oDB = Yii::app()->db;
        $oTransaction = $oDB->beginTransaction();
        try {
            $oDB->createCommand()->truncateTable('{{surveymenu_entries}}');
            $basicMenues = LsDefaultDataSets::getSurveyMenuEntryData();
            foreach ($basicMenues as $basicMenu) {
                $oDB->createCommand()->insert("{{surveymenu_entries}}", $basicMenu);
            }
            $oTransaction->commit();
        } catch (Exception $e) {
            throw $e;
        }
        return true;
    }

    private function parseUniqueNameFromTitle()
    {

        $name = preg_replace("/[^a-z]*/", "", strtolower($this->title));
        if (!preg_match("/^[a-z].*$/", $name)) {
            $name = 'm' . $name;
        }
        // The number is added to a shortened name when needed, the name column has 168 characters
        $baseName = $name = substr($name, 0, 168);
        $itrt = 0;
        while (self::model()->findByAttributes(['name' => $name]) !== null) {
            $name = substr($baseName, 0, 168 - strlen((string) $itrt)) . $itrt;
            $itrt++;
        }
        return $name;
    }

    public function save($runValidation = true, $attributes = null)
    {
        if ($this->getIsNewRecord()) {
            $this->name = $this->parseUniqueNameFromTitle();
            $this->menu_title = empty($this->menu_title) ? $this->title : $this->menu_title;
            $this->menu_description = empty($this->menu_description) ? $this->title : $this->menu_title;
        }
        return parent::save($runValidation, $attributes);
    }

    /**
     * Returns the static model of the specified AR class.
     * Please note that you should have this exact method in all your CActiveRecord descendants!
     * @param string $className active record class name.
     * @return SurveymenuEntries the static model class
     */
    public static function model($className = __CLASS__)
    {
        /** @var self $model */
        $model = parent::model($className);
        return $model;
    }


    public function delete()
    {
        if ($this->created_by != 0) {
            parent::delete();
        }
    }
}
