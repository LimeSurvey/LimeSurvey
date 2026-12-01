/**
 * Extra items of a response's "Response actions" menu in the responses table, shown right before
 * "Delete this response". A React hook, called by each row's menu.
 *
 * Empty in CE: Editions override this file (see the editor README, "shared" files).
 *
 * @param {object} options
 * @param {object} options.survey The survey of the table
 * @param {object} options.response The response of the row
 * @param {object} options.table The TanStack table, e.g. for the responses of the current page
 * @returns {object[]} Menu items ({ label, icon, onClick })
 */
// eslint-disable-next-line no-unused-vars
export const useResponseExtraActions = ({ survey, response, table }) => []
