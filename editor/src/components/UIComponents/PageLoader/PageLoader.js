/**
 * Loader that fills the page while something has to finish before it can be
 * shown, e.g. the login check or loading the translations.
 *
 * @param {Object} props Component properties. Others are passed to the container.
 * @param {string} [props.label] What the user is waiting for.
 * @returns {JSX.Element} The loader.
 */
export const PageLoader = ({ label, ...containerProps }) => (
  <div
    className="d-flex vh-100 flex-column justify-content-center align-items-center"
    {...containerProps}
  >
    <span style={{ width: 48, height: 48 }} className="loader mb-4"></span>
    {label && <h1>{label}</h1>}
  </div>
)
