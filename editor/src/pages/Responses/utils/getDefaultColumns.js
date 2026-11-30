import {
  ColumnsIcon,
  DeleteIcon,
  DownloadIcon,
  // EditIcon,
  EyeIcon,
} from 'components/icons'
import { ResponseActionsMenu } from '../components/ResponsesTable/ResponseActionsMenu'

export const SelectColumnId = 'column-select'
export const ActionsColumnId = 'response-actions'

export const getDefaultColumns = ({
  onResponseDetailViewClick = () => {},
  deleteCallback = () => {},
  showColumnsManagment = () => {},
  onDownloadAllFilesClick = () => {},
  onDeleteResponseFilesClick = () => {},
  getExtraActions = () => [],
}) => {
  return {
    SELECT: {
      id: SelectColumnId,
      maxSize: 60,
      header: ({ table }) => (
        <input
          type="checkbox"
          className="form-check-input"
          checked={table.getIsAllRowsSelected()}
          onChange={table.getToggleAllRowsSelectedHandler()}
        />
      ),
      cell: ({ row }) => (
        <input
          type="checkbox"
          className="form-check-input"
          checked={row.getIsSelected()}
          onChange={row.getToggleSelectedHandler()}
        />
      ),
    },
    ACTIONS: {
      id: ActionsColumnId,
      header: (
        <span onClick={showColumnsManagment}>
          <ColumnsIcon />
        </span>
      ),
      cell: ({ row }) => (
        <ResponseActionsMenu
          response={row?.original}
          getExtraActions={getExtraActions}
          shouldDisableIfSurveyActive={false}
          items={[
            {
              label: t('View/edit response details'),
              icon: <EyeIcon />,
              onClick: onResponseDetailViewClick,
            },
            // {
            //   label: t('Edit this response'),
            //   icon: <EditIcon />,
            //   onClick: () => {},
            // },
            {
              label: t('Download all response files'),
              icon: <DownloadIcon height={16} width={16} />,
              onClick: onDownloadAllFilesClick,
            },
            {
              label: t('Delete all response files'),
              icon: <DeleteIcon height={16} width={16} />,
              onClick: onDeleteResponseFilesClick,
            },
            {
              label: t('Delete this response'),
              icon: <DeleteIcon height={16} width={16} />,
              onClick: deleteCallback,
              className: 'delete-response-action',
            },
          ]}
          meatballClassName="responses-meatball-menu"
          actionsTitle={t('Response actions')}
          placement="left"
        />
      ),
    },
  }
}
