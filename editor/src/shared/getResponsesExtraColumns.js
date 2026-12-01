/**
 * Extra columns of the responses table, added after the question columns.
 *
 * Empty in CE: Editions override this file (see the editor README, "shared" files). The table turns
 * sorting and filtering off for these columns, since both run on the server, and leaves them out of
 * the overview's "last responses" preview.
 *
 * @param {object} options
 * @param {object} options.survey The survey of the table
 * @returns {object[]} TanStack column definitions
 */
export const getResponsesExtraColumns = ({ survey }) => [] // eslint-disable-line no-unused-vars
