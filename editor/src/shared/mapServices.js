import React from 'react'
import { TileLayer } from 'react-leaflet'

export const GOOGLE_MAPS_SERVICE = '1'
export const OPEN_STREET_MAP_SERVICE = '100'

// Service of new map questions, and of questions without a saved service
export const DEFAULT_MAP_SERVICE = OPEN_STREET_MAP_SERVICE

/**
 * Returns the mapping services to choose from in the question settings.
 * @returns {{name: string, value: string}[]} Toggle options.
 */
export const getMapServiceOptions = () => [
  { name: t('Google Maps'), value: GOOGLE_MAPS_SERVICE },
  { name: t('OpenStreetMap via MapQuest'), value: OPEN_STREET_MAP_SERVICE },
]

/**
 * Background tiles of the map preview. Must be rendered inside a MapContainer.
 * Other editions can override it to draw the tiles of the service in the "service" prop.
 */
export const MapBaseLayer = () => (
  <TileLayer url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
)
