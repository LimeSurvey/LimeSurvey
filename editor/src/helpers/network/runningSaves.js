let runningSaves = 0

/**
 * Counts a request that saves something as long as it is running.
 *
 * @param {Promise} request The request.
 * @returns {Promise} The result of the request.
 */
export const trackSave = async (request) => {
  runningSaves++
  try {
    return await request
  } finally {
    runningSaves--
  }
}

/**
 * Returns whether something is being saved: The result is unknown when the login
 * ends meanwhile.
 *
 * @returns {boolean} Whether such a request is running.
 */
export const isSaveRunning = () => runningSaves > 0
