import React from 'react'

export const RadioSelectedIcon = ({ size = 32 }) => {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 32 32"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
    >
      <rect
        // The dark mode gives the white background of the radio button a dark colour (themes/dark-mode.scss)
        className="radio-icon-background"
        x="0.665"
        y="0.665"
        width="30.67"
        height="30.67"
        rx="15.335"
        fill="white"
        stroke="#1E1E1E"
        strokeWidth="1.33"
      />
      <circle
        cx="16"
        cy="16"
        r="8.335"
        fill="#333641"
        stroke="#1E1E1E"
        strokeWidth="1.33"
      />
    </svg>
  )
}
