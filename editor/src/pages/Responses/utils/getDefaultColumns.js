import {
  ColumnsIcon,
  DeleteIcon,
  DownloadIcon,
  // EditIcon,
  EyeIcon,
} from 'components/icons'
import { MeatballMenu } from 'components/MeatballMenu/MeatballMenu'
import { STATES } from 'helpers'
import { useAppState } from 'hooks'

export const SelectColumnId = 'column-select'
export const ActionsColumnId = 'response-actions'

export const getDefaultColumns = ({
  onResponseDetailViewClick = () => {},
  deleteCallback = () => {},
  showColumnsManagment = () => {},
  onDownloadAllFilesClick = () => {},
  onDeleteResponseFilesClick = () => {},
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
      cell: () => (
        <ResponseActionsMenu
          onResponseDetailViewClick={onResponseDetailViewClick}
          deleteCallback={deleteCallback}
          onDownloadAllFilesClick={onDownloadAllFilesClick}
          onDeleteResponseFilesClick={onDeleteResponseFilesClick}
        />
      ),
    },
  }
}

/**
 * The action menu of a response row. It reads the permissions itself: The
 * table keeps its columns, so a permission reload must still reach the menu.
 * Deleting the files changes the response and needs the update permission,
 * deleting the response needs the delete permission, as the server checks.
 * @param {Object} props The component props.
 * @param {Function} props.onResponseDetailViewClick Opens the response details.
 * @param {Function} props.deleteCallback Asks to delete the response.
 * @param {Function} props.onDownloadAllFilesClick Downloads the response's files.
 * @param {Function} props.onDeleteResponseFilesClick Asks to delete the response's files.
 * @returns {JSX.Element} The menu.
 */
const ResponseActionsMenu = ({
  onResponseDetailViewClick,
  deleteCallback,
  onDownloadAllFilesClick,
  onDeleteResponseFilesClick,
}) => {
  const [canUpdateResponses] = useAppState(
    STATES.HAS_RESPONSES_UPDATE_PERMISSION
  )
  const [canDeleteResponses] = useAppState(
    STATES.HAS_RESPONSES_DELETE_PERMISSION
  )

  return (
    <MeatballMenu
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
        canUpdateResponses === true && {
          label: t('Delete all response files'),
          icon: <DeleteIcon height={16} width={16} />,
          onClick: onDeleteResponseFilesClick,
        },
        canDeleteResponses === true && {
          label: t('Delete this response'),
          icon: <DeleteIcon height={16} width={16} />,
          onClick: deleteCallback,
          className: 'delete-response-action',
        },
      ].filter(Boolean)}
      meatballClassName="responses-meatball-menu"
      actionsTitle={t('Response actions')}
      placement="left"
    />
  )
}
