/**
 * Message that takes the place of the page, e.g. when it cannot be loaded.
 *
 * @param {Object} props Component properties.
 * @param {string} props.icon Class of the icon above the title, e.g. ri-lock-line.
 * @param {string} props.title What happened.
 * @param {string} props.text What it means for the user.
 * @param {JSX.Element} [props.children] What the user can do, e.g. a link.
 * @returns {JSX.Element} The message.
 */
export const FullPageMessage = ({ icon, title, text, children }) => (
  <div className="full-page-message" role="alert">
    <div className="full-page-message-card">
      <i className={`full-page-message-icon ${icon}`} aria-hidden="true"></i>
      <h1>{title}</h1>
      <p>{text}</p>
      {children}
    </div>
  </div>
)
