import { QueryClient, defaultShouldDehydrateQuery } from '@tanstack/react-query'
import { createSyncStoragePersister } from '@tanstack/query-sync-storage-persister'

import {
  EDITOR_SHOWN_KEY,
  EFFECTIVE_PERMISSION_STATES,
  QUEUED_ACCESS_MODE_SWITCH_HAS_TOKENS_KEY,
  STATES,
} from 'helpers/constants/constants'
import { isAuthValid } from 'helpers/isAuthValid'

const millisecondsPerDay = 1000 * 60 * 60 * 24
const persistenceMaxAgeMilliseconds = millisecondsPerDay * 30

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      // These are default values and can be set per query.

      refetchOnWindowFocus: true,

      // The staleTime is the time in milliseconds after data is considered stale.
      staleTime: Infinity,

      // The cacheTime is the time in milliseconds that unused/inactive cache data remains in memory.
      // - When a query's cache becomes unused or inactive, that cache data will be garbage collected after
      // - this duration. When different cache times are specified, the longest one will be used.
      cacheTime: persistenceMaxAgeMilliseconds,
    },
  },
})

// The permission states are set when the permissions load, but some are only
// read much later, e.g. when the theme options open: Never garbage collect
// them in between. Set before any of them exists, as defaults only apply to
// queries created afterwards.
Object.values(EFFECTIVE_PERMISSION_STATES).forEach((state) =>
  queryClient.setQueryDefaults(['appState', state], { gcTime: Infinity })
)
// Likewise the participant table state before a queued access mode switch:
// Nothing reads it until the switch is taken back, maybe long after
queryClient.setQueryDefaults([QUEUED_ACCESS_MODE_SWITCH_HAS_TOKENS_KEY], {
  gcTime: Infinity,
})
// And the fingerprint of the permissions from the last survey check: The
// check while idle runs only every few minutes, and a lost fingerprint
// would miss a permission change
queryClient.setQueryDefaults([STATES.SURVEY_PERMISSIONS_HASH], {
  gcTime: Infinity,
})

// And whether the editor was shown on this page: It is only read when the login
// is checked again or ends
queryClient.setQueryDefaults([EDITOR_SHOWN_KEY], { gcTime: Infinity })

// The key in the local storage, also used by the login page of the administration
export const STORED_DATA_KEY = 'REACT_QUERY_OFFLINE_CACHE'

// Nothing is stored once the login has ended, or while the login of an open
// editor is checked again, see helpers/authState: The next person at the
// computer could read the survey, and lost changes would show up after the next
// login as if they were saved. Checked when storing, as the data was collected
// up to a second before
const loginStorage = {
  getItem: (key) => window.localStorage.getItem(key),
  setItem: (key, value) => {
    // Invalidated after another tab removed the data, without data after the
    // browser restored the page
    const authCheck = queryClient.getQueryState(['authCheck'])
    const isRechecking =
      authCheck?.isInvalidated ||
      (authCheck?.data !== true &&
        queryClient.getQueryData([EDITOR_SHOWN_KEY]) === true)
    if (isAuthValid(queryClient.getQueryData(['auth'])) && !isRechecking) {
      window.localStorage.setItem(key, value)
    }
  },
  removeItem: (key) => window.localStorage.removeItem(key),
}

const persister = createSyncStoragePersister({
  key: STORED_DATA_KEY,
  storage: process.env.NODE_ENV === 'test' ? null : loginStorage,
  serialize: (data) => {
    return JSON.stringify(data)
  },
  deserialize: (data) => {
    return JSON.parse(data)
  },
})

const commitHash = process.env.REACT_APP_COMMIT_HASH
  ? process.env.REACT_APP_COMMIT_HASH
  : ''

// Part of the buster: Raise it when data stored by an older editor must not be
// used anymore. 2: Tokens that a logout does not revoke (issue #21008)
const STORED_DATA_VERSION = 2

export const persistOptions = {
  persister,
  buster:
    process.env.REACT_APP_RELEASE +
    '-' +
    commitHash.substring(0, 10) +
    '-' +
    STORED_DATA_VERSION,
  dehydrateOptions: {
    shouldDehydrateQuery: (query) => {
      return (
        defaultShouldDehydrateQuery(query) &&
        query.meta &&
        query.meta.persist === true
      )
    },
  },
}
