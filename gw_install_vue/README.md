# Glossword installer UI prototype

This folder contains a static Vue 3 and Tailwind CSS prototype of the Glossword installer. It includes the language selection screen and all seven installation steps, but it does not connect to PHP, call an API, validate submitted values, or change files or databases.

Open `index.html` in a browser with internet access, or serve the repository root with a local HTTP server. Vue and Tailwind CSS are loaded from CDNs. The logo is reused from `1.8/gw_install/visual-theme/`.

The action list in `actions.js` is mock data used to demonstrate how Vue can render installation actions. It is not a filesystem module loader.
