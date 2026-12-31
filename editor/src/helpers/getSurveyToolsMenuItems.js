import { getSiteUrl } from './getSiteUrl'
import { hasSurveyPermission } from './surveyPagePermissions'

/**
 * Returns the Export, Import and Survey logic overview entries of the editor's
 * tools menu that the user may use. Entries are hidden without the permission
 * the server checks; the survey archive stays disabled on inactive surveys,
 * which isn't about permissions. Without any export, the Export menu is hidden.
 * @param {Object} options The menu options.
 * @param {number} options.surveyId The survey's id.
 * @param {boolean} options.isSurveyActive Whether the survey is active.
 * @param {Object} options.effective The effective permissions from the permissions endpoint.
 * @param {Function} options.onImport Opens the survey import.
 * @param {Function} options.onShowSurveyLogic Opens the logic overview of the whole survey.
 * @returns {Object[]} The menu entries.
 */
export const getSurveyToolsMenuItems = ({
  surveyId,
  isSurveyActive,
  effective = {},
  onImport,
  onShowSurveyLogic,
}) => {
  const exportUrl = (action) =>
    getSiteUrl(`/admin/export/sa/survey/action/${action}/surveyid/${surveyId}`)

  const exportItems = [
    effective.surveyExport && {
      type: 'item',
      label: t('Survey structure (.lss)'),
      url: exportUrl('exportstructurexml'),
    },
    effective.surveyArchiveExport && {
      type: 'item',
      label: t('Survey archive'),
      url: exportUrl('exportarchive'),
      disabled: {
        state: !isSurveyActive,
        tooltip: t('Only available for active surveys'),
      },
    },
    effective.surveyExport && {
      type: 'item',
      label: t('queXML format (.xml)'),
      url: exportUrl('exportstructurequexml'),
    },
    effective.surveyExport && {
      type: 'item',
      label: t('Tab-separated-values format (.txt)'),
      url: exportUrl('exportstructuretsv'),
    },
    effective.surveyExport && {
      type: 'item',
      label: t('Printable survey (.html)'),
      url: exportUrl('exportprintables'),
    },
    // As the classic printable survey page
    hasSurveyPermission(effective, 'surveycontent', 'read') && {
      type: 'item',
      label: t('Printable survey'),
      url: getSiteUrl(`/admin/printablesurvey/sa/index/surveyid/${surveyId}`),
    },
  ].filter(Boolean)

  return [
    exportItems.length > 0 && {
      type: 'submenu',
      label: t('Export'),
      submenu: exportItems,
    },
    effective.surveyCreate && {
      type: 'item',
      label: t('Import'),
      onClick: onImport,
    },
    // As the classic survey logic overview page
    hasSurveyPermission(effective, 'surveycontent', 'read') && {
      type: 'item',
      label: t('Survey logic overview'),
      onClick: onShowSurveyLogic,
    },
  ].filter(Boolean)
}
