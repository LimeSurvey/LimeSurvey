<?php

/**
 * JavaScript that removes the survey data the React editor stored in the browser, so it can't be read after a logout.
 * Also used in an HTML attribute: no double quotes. The key is STORED_DATA_KEY in editor/src/queryClient.js.
 * Set first: Open editors check their login when the key is removed, but the browser only notifies them if it existed.
 * Fails when the browser blocks the storage, but then nothing is stored.
 */

?>
try { window.localStorage.setItem('REACT_QUERY_OFFLINE_CACHE', ''); window.localStorage.removeItem('REACT_QUERY_OFFLINE_CACHE'); } catch (e) {}
