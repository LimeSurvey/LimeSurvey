import classNames from 'classnames'
import { Button } from 'components'
import { STATES } from 'helpers'
import { useAppState } from 'hooks'
import {
  DeleteIcon,
  DownloadIcon,
  Separator,
  // UploadIcon,
  XIcon,
} from 'components/icons'

export const BulkActions = ({
  table,
  selectedCount = 0,
  onDeleteClick = () => {},
  onAttachmentsDeleteClick = () => {},
  onDownloadFilesClick = () => {},
  onUnselectAll = () => {},
}) => {
  const tableHasRowsSelected = selectedCount > 0
  // As the server checks: Deleting the files changes the responses
  const [canUpdateResponses] = useAppState(
    STATES.HAS_RESPONSES_UPDATE_PERMISSION
  )
  const [canDeleteResponses] = useAppState(
    STATES.HAS_RESPONSES_DELETE_PERMISSION
  )

  const handleUnSelectAll = () => {
    table.toggleAllRowsSelected(false)
    onUnselectAll()
  }

  // The count is a styled badge, so the sentence is split around its `%s`.
  const [selectedBefore, selectedAfter] = t('%s selected').split('%s')
  return (
    <div
      className={classNames(`bulk-actions`, {
        'pointer-events-none': !tableHasRowsSelected,
      })}
      style={{
        opacity: tableHasRowsSelected ? '1' : '0',
      }}
    >
      <div className="number-selected">
        {selectedBefore}
        <span className="number">{selectedCount}</span>
        {selectedAfter}
      </div>
      <div className="separator">
        <Separator />
      </div>
      {/* <Button className="primary" variant="none">
        <UploadIcon className="bulk-icon primary" />
        {t('Export')}
      </Button> */}
      <Button onClick={() => onDownloadFilesClick(true)} variant="none">
        <DownloadIcon fill="currentColor" className="bulk-icon" />
        {t('Download files')}
      </Button>
      {canUpdateResponses === true && (
        <Button onClick={onAttachmentsDeleteClick} variant="none">
          <DeleteIcon fill="currentColor" className="bulk-icon" />
          {t('Delete attachments')}
        </Button>
      )}
      {canDeleteResponses === true && (
        <Button onClick={onDeleteClick} variant="none" className="text-danger">
          <DeleteIcon fill="currentColor" className="bulk-icon text-danger" />
          {t('Delete')}
        </Button>
      )}
      <Button onClick={handleUnSelectAll} className="x-button" variant="none">
        <XIcon className="bulk-icon" />
      </Button>
    </div>
  )
}
