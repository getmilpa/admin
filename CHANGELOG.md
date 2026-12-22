# Changelog


## [0.37.1](https://github.com/getmilpa/admin/compare/v0.40.0...v0.37.1) (2026-12-22)


### ⚠ BREAKING CHANGES

* everything under Milpa\Admin from 0.5.x is gone (controllers, coa:admin, TUI, settings store, StorageRootSource, RouteTableSource consumers). The old line stays citable at v0.5.2.
* the section and state abstraction, and the TUI screen, moved to `milpa/console`. `Milpa\Admin\Section\AdminSection` is now `Milpa\Console\Section\Section`, `AdminSectionProvider` is `SectionProvider`, `AdminTuiScreen` is `ConsoleScreen`, and the contract methods `adminSections()` / `adminSectionStates()` are `sections()` / `sectionStates()`. A plugin contributing admin sections must update its imports and those two method names.
* hosts using the Settings section must register a `Milpa\Admin\Contracts\StorageRootSource` in the container (or export `MILPA_ADMIN_SETTINGS_PATH`). Reading or writing settings without either now throws instead of resolving to a path the package invented.

### Features

* a command the panel prints carries the way to reach the house (greenhouse decisions/0560) ([#118](https://github.com/getmilpa/admin/issues/118)) ([b756fc0](https://github.com/getmilpa/admin/commit/b756fc052526ebc68f9ff084b48750793be5a955))
* a service that is down says how to bring it up ([#75](https://github.com/getmilpa/admin/issues/75)) ([74c28cc](https://github.com/getmilpa/admin/commit/74c28cc48a708ec86626a469091e8dff0d73a874))
* **admin:** show a read-only catalogue of booted plugin operations ([df39d49](https://github.com/getmilpa/admin/commit/df39d4951a786bc977bd194b086d3d31e6f53f1d))
* declare the plugin in the manifest, so enabling the capability wires it ([#67](https://github.com/getmilpa/admin/issues/67)) ([35c090d](https://github.com/getmilpa/admin/commit/35c090dee2e88b56ade27337cbbb18a3287c7ab1))
* equipping the house is a screen, not a bullet list ([#73](https://github.com/getmilpa/admin/issues/73)) ([9fdd434](https://github.com/getmilpa/admin/commit/9fdd4346e9ac346b2ece89997c014c4d50014e4c))
* **host:** a section may declare a whole view — the panel mounts it, emits one runtime and contains its failures ([#53](https://github.com/getmilpa/admin/issues/53)) ([e8824c7](https://github.com/getmilpa/admin/commit/e8824c7fffd33b94f095fdfd362a54aba7c95290))
* **host:** a section receives the principal, the host paints "declared by", the sidebar groups sections ([#49](https://github.com/getmilpa/admin/issues/49)) ([c5b40be](https://github.com/getmilpa/admin/commit/c5b40be0e1ba56ea129f7195dadeaf5cb931f0f3))
* **house:** the panel can apply a newer framework, through the same door as install ([#102](https://github.com/getmilpa/admin/issues/102)) ([862cc9d](https://github.com/getmilpa/admin/commit/862cc9d595f9d3584986e63f07015f0035abf872))
* milpa/admin initial public release ([1bc6921](https://github.com/getmilpa/admin/commit/1bc6921be571a0bd81d1c41d3fd444bfed6468af))
* **panel:** the panel brings its door and declares what its operator needs (greenhouse 0498) ([#114](https://github.com/getmilpa/admin/issues/114)) ([ef1bf2e](https://github.com/getmilpa/admin/commit/ef1bf2e30902e3e7acb1d11ff4c4dfedb329d7f3))
* publish the auth-backed HTTP policy for operations ([350fb31](https://github.com/getmilpa/admin/commit/350fb3150ba2a3e99cbe32249bc03c6a0555b140))
* read versioned timelines and separate current graduation from history ([#139](https://github.com/getmilpa/admin/issues/139)) ([57f55db](https://github.com/getmilpa/admin/commit/57f55dbcfca67b541f022bf1541016cb11496c63))
* rebuild the panel for the framework — a section is a component a plugin declares ([#37](https://github.com/getmilpa/admin/issues/37)) ([c93e874](https://github.com/getmilpa/admin/commit/c93e8741a96acc2cbfcd0b7c00e1daa755bd49bb))
* resolve view signals with authenticated render context ([#110](https://github.com/getmilpa/admin/issues/110)) ([7e24781](https://github.com/getmilpa/admin/commit/7e24781c8f1d8beacb1f6e22cfd91b49b4dfd616))
* **section:** a declared view can name files no single component of it owns ([#84](https://github.com/getmilpa/admin/issues/84)) ([28841ce](https://github.com/getmilpa/admin/commit/28841ce4e05a9e500954229899f5736feba20023))
* **section:** a section can belong under another, reached through its parent's gear ([#79](https://github.com/getmilpa/admin/issues/79)) ([18f0148](https://github.com/getmilpa/admin/commit/18f014830f1f28a7ed2c9be937ed06493fc587a0))
* **shell:** the sidebar's footer says which versions this panel runs ([#81](https://github.com/getmilpa/admin/issues/81)) ([5525a61](https://github.com/getmilpa/admin/commit/5525a6188fba1e16680f828905c0df3b6e51002b))
* show the current request identity in the panel ([aed25c7](https://github.com/getmilpa/admin/commit/aed25c78a695aa4b285aff543608193b2dd3a7a3))
* **stack:** the Stack section says when a port is taken by something else ([#116](https://github.com/getmilpa/admin/issues/116)) ([d5607b5](https://github.com/getmilpa/admin/commit/d5607b5dd1bcd0cbd6f2b07f461037ee6cbbdf20))
* the Dev tools section — the ledgers the house already writes, read; nothing runs ([#43](https://github.com/getmilpa/admin/issues/43)) ([819e6f0](https://github.com/getmilpa/admin/commit/819e6f0d403a804b7735934ec24cfd6bfab6e586))
* the host says where settings live, the package stops guessing ([9efa710](https://github.com/getmilpa/admin/commit/9efa7107191a43511c404f0b80631467eecccd3a))
* the house says what it has changed since it was born ([#95](https://github.com/getmilpa/admin/issues/95)) ([2293fbe](https://github.com/getmilpa/admin/commit/2293fbefbf31f02ddcd47cc458cf4aa66ef2dde6))
* the panel can enable a capability, without stepping around the gate ([#55](https://github.com/getmilpa/admin/issues/55)) ([2c8f84e](https://github.com/getmilpa/admin/commit/2c8f84e003a849d468420633b6f55863dc534e20))
* the panel declares its own icon so nothing guesses at the root ([#89](https://github.com/getmilpa/admin/issues/89)) ([484dd0c](https://github.com/getmilpa/admin/commit/484dd0cb10da1af1faf7aca296167fafda91fe47))
* the panel declares the four events it dispatches ([#61](https://github.com/getmilpa/admin/issues/61)) ([f45685a](https://github.com/getmilpa/admin/commit/f45685ae7a539603bf6d51027102f130a7d9a0a8))
* the panel declares the type that makes it discoverable ([#65](https://github.com/getmilpa/admin/issues/65)) ([6224102](https://github.com/getmilpa/admin/commit/62241025bca6fa4e49dd08bff1de7f637bb46c1f))
* the panel mounts what its Install button needs ([#69](https://github.com/getmilpa/admin/issues/69)) ([57d9eb7](https://github.com/getmilpa/admin/commit/57d9eb70a1061653c71a34aee004c33f31c1a02c))
* the panel names its event holder in its manifest ([#63](https://github.com/getmilpa/admin/issues/63)) ([85af341](https://github.com/getmilpa/admin/commit/85af34179b208355b19faae58053166f918195b8))
* the panel opens on the house, not on a table of class names ([#77](https://github.com/getmilpa/admin/issues/77)) ([a255ec2](https://github.com/getmilpa/admin/commit/a255ec279ce0890c44ff2b65a4b64b7d39d9d911))
* the panel wears the house — its mark and its glyphs ([#71](https://github.com/getmilpa/admin/issues/71)) ([6a90ea5](https://github.com/getmilpa/admin/commit/6a90ea52a65c1ee50b662a30f80cf6bcc713f49c))
* the Settings section — what the app declared, with its source; a misdeclared gate falls back to loopback-only ([#41](https://github.com/getmilpa/admin/issues/41)) ([1ac36f0](https://github.com/getmilpa/admin/commit/1ac36f0fe2cd241a7d5551173431d90a70abb1af))
* the shell moves to milpa/console; admin keeps the web panel ([2c80681](https://github.com/getmilpa/admin/commit/2c80681dc32547dcac18a8a7ddbdfc4228458ef7))
* the sidebar says which framework the house runs on ([#93](https://github.com/getmilpa/admin/issues/93)) ([a732908](https://github.com/getmilpa/admin/commit/a7329086c172825f65a72e034606e2515bd10eb3))
* the Stack section — plugins declare the services they need; the panel shows, probes and projects them ([#39](https://github.com/getmilpa/admin/issues/39)) ([b4aedba](https://github.com/getmilpa/admin/commit/b4aedbaec2ee1caa2c3384426922e53d79fd056e))
* the third point is a verb — what a newer skeleton would do to this house ([#97](https://github.com/getmilpa/admin/issues/97)) ([cecc9e9](https://github.com/getmilpa/admin/commit/cecc9e9f5111a9c866cdd72269a2a4ad3ee22639))
* the topbar says who is signed in, and a passkey gate is named as such ([#45](https://github.com/getmilpa/admin/issues/45)) ([b891e7b](https://github.com/getmilpa/admin/commit/b891e7bbe656f02e634749b0f864bfa88c50bdf2))
* the verb gets its button, and the panel says what an update would touch ([#99](https://github.com/getmilpa/admin/issues/99)) ([9a6bd64](https://github.com/getmilpa/admin/commit/9a6bd645d29f3cacd55c93345b4b163885e262ae))
* **tui:** every section of the panel, in the terminal — one declaration, two surfaces ([#57](https://github.com/getmilpa/admin/issues/57)) ([20cc6f7](https://github.com/getmilpa/admin/commit/20cc6f77c4f2d408b8712bcdce77b9780eddd1e8))
* upgrade capability briefing to micro-contract ([#131](https://github.com/getmilpa/admin/issues/131)) ([19fea0e](https://github.com/getmilpa/admin/commit/19fea0e31c5c12058447db6dbac2005d8f098063))


### Bug Fixes

* accept milpa/command ^0.7 so this package installs again ([#21](https://github.com/getmilpa/admin/issues/21)) ([5dc9c09](https://github.com/getmilpa/admin/commit/5dc9c09aeb503791eca745e019cc3937c22c06bb))
* accept milpa/plugin ^0.11, closing the chain ([#23](https://github.com/getmilpa/admin/issues/23)) ([c41f96d](https://github.com/getmilpa/admin/commit/c41f96d1e4134858e6ffc942aa4180e19476a94b))
* **admin:** coordinate nonce journal checks with concurrent writers ([#144](https://github.com/getmilpa/admin/issues/144)) ([226c060](https://github.com/getmilpa/admin/commit/226c0609de025a3823f9fdac5f97d3be0d616b13))
* **admin:** protect panel signing keys and reject replayed state ([#141](https://github.com/getmilpa/admin/issues/141)) ([f27d823](https://github.com/getmilpa/admin/commit/f27d8233945bbbef7ee322bf3426c6420c426432))
* **admin:** register the loopback gate — DIContainer::has() is true for any auto-wirable class ([#47](https://github.com/getmilpa/admin/issues/47)) ([845dfe4](https://github.com/getmilpa/admin/commit/845dfe4b531e72dca7a5c649ec49ef5d23045e5c))
* **assets:** re-vendor the design bundle so [hidden] does not render ([#87](https://github.com/getmilpa/admin/issues/87)) ([b06aa0d](https://github.com/getmilpa/admin/commit/b06aa0d5e970236d09114e478273e1da56e79835))
* **assets:** the panel asks the design system instead of supplying it ([#106](https://github.com/getmilpa/admin/issues/106)) ([9238f8d](https://github.com/getmilpa/admin/commit/9238f8d980892705a6ffd04bd259d3a6f6f97c29))
* catch up with the family's published versions ([d32fd96](https://github.com/getmilpa/admin/commit/d32fd96a08acf402559ebbbb85b4bf50991b675d))
* declare milpa/live, which this package was using without asking ([ca5c329](https://github.com/getmilpa/admin/commit/ca5c32965bc85875ccca8b0428d578da07ad56d3))
* **deps:** admite milpa/live-tui ^0.6 ([cecdfda](https://github.com/getmilpa/admin/commit/cecdfdae1c55ca985ba9af278f82d604141fc847))
* **deps:** el pin de milpa/command deja de ser una jaula de un minor ([f9aae17](https://github.com/getmilpa/admin/commit/f9aae17dc886afffcf0548a4fde8fc3498dc444e))
* **deps:** el pin de milpa/console deja de ser una jaula de un minor ([21b9a04](https://github.com/getmilpa/admin/commit/21b9a04cef4002e5b7fbb11adf731174f1c38ffc))
* **deps:** el pin de milpa/core acepta la linea 0.7 ([ffebc19](https://github.com/getmilpa/admin/commit/ffebc19a854d54a5fcbfa811eefe847b8f9f2a8a))
* **deps:** el rango de milpa/plugin admite 0.10 ([31f8016](https://github.com/getmilpa/admin/commit/31f801605a8d062961b073bc38d039a26909a50f))
* **deps:** publica el rango ensanchado de milpa/plugin ([d230064](https://github.com/getmilpa/admin/commit/d2300642a5cf2dbe65d724dbefa921d064bf9f76))
* **deps:** también se ensancharon milpa/command a ^0.6 y milpa/live-tui a ^0.7 ([7a09143](https://github.com/getmilpa/admin/commit/7a09143d2da3cda07f6b4d7c49eed5ca8c3314be))
* **design:** paint the canvas, a base layer under the bundle, panels with a header and a body, a section that fills the main ([#51](https://github.com/getmilpa/admin/issues/51)) ([635ad10](https://github.com/getmilpa/admin/commit/635ad10a5964c5fbc5e87bff4741b53a9a44e507))
* **manifest:** the briefing names commands that run ([#112](https://github.com/getmilpa/admin/issues/112)) ([ebaaed3](https://github.com/getmilpa/admin/commit/ebaaed379512f57da2acbb34a75c1059d49417f0))
* **manifest:** upgrade capability briefing, contracts, and metadata ([#133](https://github.com/getmilpa/admin/issues/133)) ([2f88705](https://github.com/getmilpa/admin/commit/2f8870578e3dae1a801a02e8b689995ee9a97dc0))
* **panel:** the commands the panel prints can be typed ([#104](https://github.com/getmilpa/admin/issues/104)) ([7bf3991](https://github.com/getmilpa/admin/commit/7bf3991a8fbca833199ca72658f3ef7abcab2c0e))
* require milpa/console ^0.2 so this package installs beside the family ([5811430](https://github.com/getmilpa/admin/commit/5811430ee630f7002be2e200c1c68a720aa8435f))
* require milpa/console ^0.3 ([fa2b3f5](https://github.com/getmilpa/admin/commit/fa2b3f5ac74fa7c2fd5e8158f568f165a111ac8c))
* require milpa/console ^0.6 and milpa/live-tui ^0.4 ([638403a](https://github.com/getmilpa/admin/commit/638403ab2167c22df11c51dea0178e70aa218973))
* require milpa/plugin ^0.5 and milpa/runtime ^0.7 ([ca3f802](https://github.com/getmilpa/admin/commit/ca3f802d1f5096ad30368b193889b4228e8aad98))
* require milpa/plugin ^0.6 ([5813f50](https://github.com/getmilpa/admin/commit/5813f50d7cc46009099a6ff4f8c6b04d8f223221))
* require milpa/plugin ^0.6 and milpa/console ^0.4.1 ([581ead9](https://github.com/getmilpa/admin/commit/581ead952fd113167c778b1ffaedd2c9de780e00))
* show catalogue provenance and confirm installs in the plugins panel ([#137](https://github.com/getmilpa/admin/issues/137)) ([5e06c8e](https://github.com/getmilpa/admin/commit/5e06c8eaea73e5066b4c6aac02f1a051efa7dcfb))
* state without a menu is still inspectable ([de871b7](https://github.com/getmilpa/admin/commit/de871b729d69b5cf9dcda8d961420941bf2be47e))
* stream session data for the Dev tools overview and timeline ([#135](https://github.com/getmilpa/admin/issues/135)) ([017db0d](https://github.com/getmilpa/admin/commit/017db0d5d9c41eebe244da4ff44e53670908bd3f))
* the auth-backed HTTP policy now lives in milpa/auth ([f45234e](https://github.com/getmilpa/admin/commit/f45234ea8933a211be79fcd4f56212d5ef962cf4))
* the panel's Install button has a judge, or says it has none ([#91](https://github.com/getmilpa/admin/issues/91)) ([64cf8aa](https://github.com/getmilpa/admin/commit/64cf8aa272b2af44ed1e36c345cc1a6fc27852e9))
* the Routes section lists only routes of plugins that booted ([#59](https://github.com/getmilpa/admin/issues/59)) ([f056031](https://github.com/getmilpa/admin/commit/f056031ab8c1936849f57323e4d56b37b0bce197))
* widen milpa/command and milpa/plugin pins to accept the 0.5/0.8 minors ([7a9e551](https://github.com/getmilpa/admin/commit/7a9e55160ed806fb888643c2d4b011ce0cca9e4c))
* widen the milpa/live-tui pin to accept the 0.5 minor ([43c987a](https://github.com/getmilpa/admin/commit/43c987a2f1486a7cd07c42986dfa0bd099b1db93))


### Miscellaneous Chores

* release 0.1.0 ([5ced033](https://github.com/getmilpa/admin/commit/5ced033cf80d566aa6fd37dbcd5b19f35494526b))
* release 0.37.1 ([#123](https://github.com/getmilpa/admin/issues/123)) ([1d56168](https://github.com/getmilpa/admin/commit/1d561687ed29525805e6a462ef4ffbfc919a5f3e))

## [0.40.0](https://github.com/getmilpa/admin/compare/v0.39.2...v0.40.0) (2026-12-22)


### Features

* **admin:** show a read-only catalogue of booted plugin operations ([df39d49](https://github.com/getmilpa/admin/commit/df39d4951a786bc977bd194b086d3d31e6f53f1d))

## [0.39.2](https://github.com/getmilpa/admin/compare/v0.39.1...v0.39.2) (2026-12-20)


### Bug Fixes

* **admin:** coordinate nonce journal checks with concurrent writers ([#144](https://github.com/getmilpa/admin/issues/144)) ([226c060](https://github.com/getmilpa/admin/commit/226c0609de025a3823f9fdac5f97d3be0d616b13))

## [0.39.1](https://github.com/getmilpa/admin/compare/v0.39.0...v0.39.1) (2026-12-20)


### Bug Fixes

* **admin:** protect panel signing keys and reject replayed state ([#141](https://github.com/getmilpa/admin/issues/141)) ([f27d823](https://github.com/getmilpa/admin/commit/f27d8233945bbbef7ee322bf3426c6420c426432))

## [0.39.0](https://github.com/getmilpa/admin/compare/v0.38.3...v0.39.0) (2026-12-19)

### Features

* Read versioned and original session records together in Dev tools. Count corrupt records as unreadable before building the overview or timeline.
* Distinguish the displayed manifest from its graduation evidence in the Plugins panel. Filter by status, compare current graduations with the full history and open reviewed evidence from recognized citations.
* When installed, `milpa/event-store` must be at least 0.6.

## [0.38.3](https://github.com/getmilpa/admin/compare/v0.38.2...v0.38.3) (2026-12-19)


### Features

* Show the verification status, signing key and age of the capability index in the Plugins panel. Each entry includes publisher, version and release evidence when available.
* Filter the catalogue in the browser or use the search form without JavaScript.
* Require explicit confirmation before installing a capability and keep the confirmation token out of URLs and request bodies.

## [0.38.2](https://github.com/getmilpa/admin/compare/v0.38.1...v0.38.2) (2026-12-19)


### Bug Fixes

* Stream file-backed Dev tools views while preserving the original session events and unreadable line counts.
* Call the release guard directly and reject incomplete checks or active workflows after timeout.

## [0.38.1](https://github.com/getmilpa/admin/compare/v0.38.0...v0.38.1) (2026-12-16)


### Bug Fixes

* **manifest:** upgrade capability briefing, contracts, and metadata ([#133](https://github.com/getmilpa/admin/issues/133)) ([2f88705](https://github.com/getmilpa/admin/commit/2f8870578e3dae1a801a02e8b689995ee9a97dc0))

## [0.38.0](https://github.com/getmilpa/admin/compare/v0.37.1...v0.38.0) (2026-12-14)


### Features

* upgrade capability briefing to micro-contract ([#131](https://github.com/getmilpa/admin/issues/131)) ([19fea0e](https://github.com/getmilpa/admin/commit/19fea0e31c5c12058447db6dbac2005d8f098063))

## [0.37.1](https://github.com/getmilpa/admin/compare/v0.37.0...v0.37.1) (2026-10-11)


### Miscellaneous Chores

* release 0.37.1 ([#123](https://github.com/getmilpa/admin/issues/123)) ([1d56168](https://github.com/getmilpa/admin/commit/1d561687ed29525805e6a462ef4ffbfc919a5f3e))

## [0.37.0](https://github.com/getmilpa/admin/compare/v0.36.0...v0.37.0) (2026-10-03)


### Features

* a command the panel prints carries the way to reach the house (greenhouse decisions/0560) ([#118](https://github.com/getmilpa/admin/issues/118)) ([b756fc0](https://github.com/getmilpa/admin/commit/b756fc052526ebc68f9ff084b48750793be5a955))

## [0.36.0](https://github.com/getmilpa/admin/compare/v0.35.0...v0.36.0) (2026-09-28)


### Features

* **stack:** the Stack section says when a port is taken by something else ([#116](https://github.com/getmilpa/admin/issues/116)) ([d5607b5](https://github.com/getmilpa/admin/commit/d5607b5dd1bcd0cbd6f2b07f461037ee6cbbdf20))

## [0.35.0](https://github.com/getmilpa/admin/compare/v0.34.1...v0.35.0) (2026-09-28)


### Features

* **panel:** the panel brings its door and declares what its operator needs (greenhouse 0498) ([#114](https://github.com/getmilpa/admin/issues/114)) ([ef1bf2e](https://github.com/getmilpa/admin/commit/ef1bf2e30902e3e7acb1d11ff4c4dfedb329d7f3))

## [0.34.1](https://github.com/getmilpa/admin/compare/v0.34.0...v0.34.1) (2026-09-23)


### Bug Fixes

* **manifest:** the briefing names commands that run ([#112](https://github.com/getmilpa/admin/issues/112)) ([ebaaed3](https://github.com/getmilpa/admin/commit/ebaaed379512f57da2acbb34a75c1059d49417f0))

## [0.34.0](https://github.com/getmilpa/admin/compare/v0.33.0...v0.34.0) (2026-09-15)


### Features

* resolve view signals with authenticated render context ([#110](https://github.com/getmilpa/admin/issues/110)) ([7e24781](https://github.com/getmilpa/admin/commit/7e24781c8f1d8beacb1f6e22cfd91b49b4dfd616))

## [0.33.0](https://github.com/getmilpa/admin/compare/v0.32.2...v0.33.0) (2026-09-12)


### Features

* show the current request identity in the panel ([aed25c7](https://github.com/getmilpa/admin/commit/aed25c78a695aa4b285aff543608193b2dd3a7a3))

## [0.32.2](https://github.com/getmilpa/admin/compare/v0.32.1...v0.32.2) (2026-09-11)


### Bug Fixes

* **assets:** the panel asks the design system instead of supplying it ([#106](https://github.com/getmilpa/admin/issues/106)) ([9238f8d](https://github.com/getmilpa/admin/commit/9238f8d980892705a6ffd04bd259d3a6f6f97c29))

## [0.32.1](https://github.com/getmilpa/admin/compare/v0.32.0...v0.32.1) (2026-09-11)


### Bug Fixes

* **panel:** the commands the panel prints can be typed ([#104](https://github.com/getmilpa/admin/issues/104)) ([7bf3991](https://github.com/getmilpa/admin/commit/7bf3991a8fbca833199ca72658f3ef7abcab2c0e))

## [0.32.0](https://github.com/getmilpa/admin/compare/v0.31.0...v0.32.0) (2026-09-11)


### Features

* **house:** the panel can apply a newer framework, through the same door as install ([#102](https://github.com/getmilpa/admin/issues/102)) ([862cc9d](https://github.com/getmilpa/admin/commit/862cc9d595f9d3584986e63f07015f0035abf872))

## [0.31.0](https://github.com/getmilpa/admin/compare/v0.30.0...v0.31.0) (2026-09-10)


### Features

* the verb gets its button, and the panel says what an update would touch ([#99](https://github.com/getmilpa/admin/issues/99)) ([9a6bd64](https://github.com/getmilpa/admin/commit/9a6bd645d29f3cacd55c93345b4b163885e262ae))

## [0.30.0](https://github.com/getmilpa/admin/compare/v0.29.0...v0.30.0) (2026-09-10)


### Features

* the third point is a verb — what a newer skeleton would do to this house ([#97](https://github.com/getmilpa/admin/issues/97)) ([cecc9e9](https://github.com/getmilpa/admin/commit/cecc9e9f5111a9c866cdd72269a2a4ad3ee22639))

## [0.29.0](https://github.com/getmilpa/admin/compare/v0.28.0...v0.29.0) (2026-09-10)


### Features

* the house says what it has changed since it was born ([#95](https://github.com/getmilpa/admin/issues/95)) ([2293fbe](https://github.com/getmilpa/admin/commit/2293fbefbf31f02ddcd47cc458cf4aa66ef2dde6))

## [0.28.0](https://github.com/getmilpa/admin/compare/v0.27.1...v0.28.0) (2026-09-10)


### Features

* the sidebar says which framework the house runs on ([#93](https://github.com/getmilpa/admin/issues/93)) ([a732908](https://github.com/getmilpa/admin/commit/a7329086c172825f65a72e034606e2515bd10eb3))

## [0.27.1](https://github.com/getmilpa/admin/compare/v0.27.0...v0.27.1) (2026-09-10)


### Bug Fixes

* the panel's Install button has a judge, or says it has none ([#91](https://github.com/getmilpa/admin/issues/91)) ([64cf8aa](https://github.com/getmilpa/admin/commit/64cf8aa272b2af44ed1e36c345cc1a6fc27852e9))

## [0.27.0](https://github.com/getmilpa/admin/compare/v0.26.1...v0.27.0) (2026-09-10)


### Features

* the panel declares its own icon so nothing guesses at the root ([#89](https://github.com/getmilpa/admin/issues/89)) ([484dd0c](https://github.com/getmilpa/admin/commit/484dd0cb10da1af1faf7aca296167fafda91fe47))

## [0.26.1](https://github.com/getmilpa/admin/compare/v0.26.0...v0.26.1) (2026-09-10)


### Bug Fixes

* **assets:** re-vendor the design bundle so [hidden] does not render ([#87](https://github.com/getmilpa/admin/issues/87)) ([b06aa0d](https://github.com/getmilpa/admin/commit/b06aa0d5e970236d09114e478273e1da56e79835))

## [0.26.0](https://github.com/getmilpa/admin/compare/v0.25.0...v0.26.0) (2026-09-10)


### Features

* **section:** a declared view can name files no single component of it owns ([#84](https://github.com/getmilpa/admin/issues/84)) ([28841ce](https://github.com/getmilpa/admin/commit/28841ce4e05a9e500954229899f5736feba20023))

## [0.25.0](https://github.com/getmilpa/admin/compare/v0.24.0...v0.25.0) (2026-09-10)


### Features

* **shell:** the sidebar's footer says which versions this panel runs ([#81](https://github.com/getmilpa/admin/issues/81)) ([5525a61](https://github.com/getmilpa/admin/commit/5525a6188fba1e16680f828905c0df3b6e51002b))

## [0.24.0](https://github.com/getmilpa/admin/compare/v0.23.0...v0.24.0) (2026-09-10)


### Features

* **section:** a section can belong under another, reached through its parent's gear ([#79](https://github.com/getmilpa/admin/issues/79)) ([18f0148](https://github.com/getmilpa/admin/commit/18f014830f1f28a7ed2c9be937ed06493fc587a0))

## [0.23.0](https://github.com/getmilpa/admin/compare/v0.22.0...v0.23.0) (2026-09-10)


### Features

* the panel opens on the house, not on a table of class names ([#77](https://github.com/getmilpa/admin/issues/77)) ([a255ec2](https://github.com/getmilpa/admin/commit/a255ec279ce0890c44ff2b65a4b64b7d39d9d911))

## [0.22.0](https://github.com/getmilpa/admin/compare/v0.21.0...v0.22.0) (2026-09-09)


### Features

* a service that is down says how to bring it up ([#75](https://github.com/getmilpa/admin/issues/75)) ([74c28cc](https://github.com/getmilpa/admin/commit/74c28cc48a708ec86626a469091e8dff0d73a874))

## [0.21.0](https://github.com/getmilpa/admin/compare/v0.20.0...v0.21.0) (2026-09-09)


### Features

* equipping the house is a screen, not a bullet list ([#73](https://github.com/getmilpa/admin/issues/73)) ([9fdd434](https://github.com/getmilpa/admin/commit/9fdd4346e9ac346b2ece89997c014c4d50014e4c))

## [0.20.0](https://github.com/getmilpa/admin/compare/v0.19.0...v0.20.0) (2026-09-09)


### Features

* the panel wears the house — its mark and its glyphs ([#71](https://github.com/getmilpa/admin/issues/71)) ([6a90ea5](https://github.com/getmilpa/admin/commit/6a90ea52a65c1ee50b662a30f80cf6bcc713f49c))

## [0.19.0](https://github.com/getmilpa/admin/compare/v0.18.0...v0.19.0) (2026-09-09)


### Features

* the panel mounts what its Install button needs ([#69](https://github.com/getmilpa/admin/issues/69)) ([57d9eb7](https://github.com/getmilpa/admin/commit/57d9eb70a1061653c71a34aee004c33f31c1a02c))

## [0.18.0](https://github.com/getmilpa/admin/compare/v0.17.0...v0.18.0) (2026-09-09)


### Features

* declare the plugin in the manifest, so enabling the capability wires it ([#67](https://github.com/getmilpa/admin/issues/67)) ([35c090d](https://github.com/getmilpa/admin/commit/35c090dee2e88b56ade27337cbbb18a3287c7ab1))

## [0.17.0](https://github.com/getmilpa/admin/compare/v0.16.0...v0.17.0) (2026-09-08)


### Features

* the panel declares the type that makes it discoverable ([#65](https://github.com/getmilpa/admin/issues/65)) ([6224102](https://github.com/getmilpa/admin/commit/62241025bca6fa4e49dd08bff1de7f637bb46c1f))

## [0.16.0](https://github.com/getmilpa/admin/compare/v0.15.0...v0.16.0) (2026-09-08)


### Features

* the panel names its event holder in its manifest ([#63](https://github.com/getmilpa/admin/issues/63)) ([85af341](https://github.com/getmilpa/admin/commit/85af34179b208355b19faae58053166f918195b8))

## [0.15.0](https://github.com/getmilpa/admin/compare/v0.14.1...v0.15.0) (2026-09-08)


### Features

* the panel declares the four events it dispatches ([#61](https://github.com/getmilpa/admin/issues/61)) ([f45685a](https://github.com/getmilpa/admin/commit/f45685ae7a539603bf6d51027102f130a7d9a0a8))

## [0.14.1](https://github.com/getmilpa/admin/compare/v0.14.0...v0.14.1) (2026-09-08)


### Bug Fixes

* the Routes section lists only routes of plugins that booted ([#59](https://github.com/getmilpa/admin/issues/59)) ([f056031](https://github.com/getmilpa/admin/commit/f056031ab8c1936849f57323e4d56b37b0bce197))

## [0.14.0](https://github.com/getmilpa/admin/compare/v0.13.0...v0.14.0) (2026-09-07)


### Features

* **tui:** every section of the panel, in the terminal — one declaration, two surfaces ([#57](https://github.com/getmilpa/admin/issues/57)) ([20cc6f7](https://github.com/getmilpa/admin/commit/20cc6f77c4f2d408b8712bcdce77b9780eddd1e8))

## [0.13.0](https://github.com/getmilpa/admin/compare/v0.12.0...v0.13.0) (2026-09-07)


### Features

* the panel can enable a capability, without stepping around the gate ([#55](https://github.com/getmilpa/admin/issues/55)) ([2c8f84e](https://github.com/getmilpa/admin/commit/2c8f84e003a849d468420633b6f55863dc534e20))

## [0.12.0](https://github.com/getmilpa/admin/compare/v0.11.1...v0.12.0) (2026-09-06)


### Features

* **host:** a section may declare a whole view — the panel mounts it, emits one runtime and contains its failures ([#53](https://github.com/getmilpa/admin/issues/53)) ([e8824c7](https://github.com/getmilpa/admin/commit/e8824c7fffd33b94f095fdfd362a54aba7c95290))

## [0.11.1](https://github.com/getmilpa/admin/compare/v0.11.0...v0.11.1) (2026-09-05)


### Bug Fixes

* **design:** paint the canvas, a base layer under the bundle, panels with a header and a body, a section that fills the main ([#51](https://github.com/getmilpa/admin/issues/51)) ([635ad10](https://github.com/getmilpa/admin/commit/635ad10a5964c5fbc5e87bff4741b53a9a44e507))

## [0.11.0](https://github.com/getmilpa/admin/compare/v0.10.1...v0.11.0) (2026-09-05)


### Features

* **host:** a section receives the principal, the host paints "declared by", the sidebar groups sections ([#49](https://github.com/getmilpa/admin/issues/49)) ([c5b40be](https://github.com/getmilpa/admin/commit/c5b40be0e1ba56ea129f7195dadeaf5cb931f0f3))

## [0.10.1](https://github.com/getmilpa/admin/compare/v0.10.0...v0.10.1) (2026-09-05)


### Bug Fixes

* **admin:** register the loopback gate — DIContainer::has() is true for any auto-wirable class ([#47](https://github.com/getmilpa/admin/issues/47)) ([845dfe4](https://github.com/getmilpa/admin/commit/845dfe4b531e72dca7a5c649ec49ef5d23045e5c))

## [0.10.0](https://github.com/getmilpa/admin/compare/v0.9.0...v0.10.0) (2026-09-05)


### Features

* the topbar says who is signed in, and a passkey gate is named as such ([#45](https://github.com/getmilpa/admin/issues/45)) ([b891e7b](https://github.com/getmilpa/admin/commit/b891e7bbe656f02e634749b0f864bfa88c50bdf2))

## [0.9.0](https://github.com/getmilpa/admin/compare/v0.8.0...v0.9.0) (2026-09-04)


### Features

* the Dev tools section — the ledgers the house already writes, read; nothing runs ([#43](https://github.com/getmilpa/admin/issues/43)) ([819e6f0](https://github.com/getmilpa/admin/commit/819e6f0d403a804b7735934ec24cfd6bfab6e586))

## [0.8.0](https://github.com/getmilpa/admin/compare/v0.7.0...v0.8.0) (2026-09-04)


### Features

* the Settings section — what the app declared, with its source; a misdeclared gate falls back to loopback-only ([#41](https://github.com/getmilpa/admin/issues/41)) ([1ac36f0](https://github.com/getmilpa/admin/commit/1ac36f0fe2cd241a7d5551173431d90a70abb1af))

## [0.7.0](https://github.com/getmilpa/admin/compare/v0.6.0...v0.7.0) (2026-09-04)


### Features

* the Stack section — plugins declare the services they need; the panel shows, probes and projects them ([#39](https://github.com/getmilpa/admin/issues/39)) ([b4aedba](https://github.com/getmilpa/admin/commit/b4aedbaec2ee1caa2c3384426922e53d79fd056e))

## [0.6.0](https://github.com/getmilpa/admin/compare/v0.5.2...v0.6.0) (2026-09-04)


### ⚠ BREAKING CHANGES

* everything under Milpa\Admin from 0.5.x is gone (controllers, coa:admin, TUI, settings store, StorageRootSource, RouteTableSource consumers). The old line stays citable at v0.5.2.

### Features

* rebuild the panel for the framework — a section is a component a plugin declares ([#37](https://github.com/getmilpa/admin/issues/37)) ([c93e874](https://github.com/getmilpa/admin/commit/c93e8741a96acc2cbfcd0b7c00e1daa755bd49bb))

## [0.4.15](https://github.com/getmilpa/admin/releases/tag/v0.4.15) (2026-08-12)

Accepts `milpa/console ^0.9`, where consent is decided for the **invocation** rather than for the operation in the abstract — an operation may declare that a given argument brings its ceiling down, and `console v0.9.0` is where that declaration is finally read.

This package declares no descent yet. Capping console at `^0.8` only kept it on the version where the field had no reader.

## [0.4.14](https://github.com/getmilpa/admin/releases/tag/v0.4.14) (2026-08-12)

Accepts `milpa/command ^0.8`, which ships the descent field — an argument that lowers an operation's ceiling, with its reason carried in the declaration.

Widening only: no behaviour changes here. Capping the atom at `^0.7` is what stopped anything downstream from resolving a version that uses it; greenhouse `evidence/0151` measured eight packages holding that cap.

## [0.4.13](https://github.com/getmilpa/admin/compare/v0.4.12...v0.4.13) (2026-08-12)


### Bug Fixes

* accept milpa/plugin ^0.11, closing the chain ([#23](https://github.com/getmilpa/admin/issues/23)) ([c41f96d](https://github.com/getmilpa/admin/commit/c41f96d1e4134858e6ffc942aa4180e19476a94b))

## [0.4.12](https://github.com/getmilpa/admin/compare/v0.4.11...v0.4.12) (2026-08-11)


### Bug Fixes

* accept milpa/command ^0.7 so this package installs again ([#21](https://github.com/getmilpa/admin/issues/21)) ([5dc9c09](https://github.com/getmilpa/admin/commit/5dc9c09aeb503791eca745e019cc3937c22c06bb))

## [0.4.11](https://github.com/getmilpa/admin/compare/v0.4.10...v0.4.11) (2026-08-05)


### Bug Fixes

* **deps:** el rango de milpa/plugin admite 0.10 ([31f8016](https://github.com/getmilpa/admin/commit/31f801605a8d062961b073bc38d039a26909a50f))
* **deps:** también se ensancharon milpa/command a ^0.6 y milpa/live-tui a ^0.7 ([7a09143](https://github.com/getmilpa/admin/commit/7a09143d2da3cda07f6b4d7c49eed5ca8c3314be))

## [0.4.10](https://github.com/getmilpa/admin/compare/v0.4.9...v0.4.10) (2026-08-04)


### Bug Fixes

* **deps:** admite milpa/live-tui ^0.6 ([cecdfda](https://github.com/getmilpa/admin/commit/cecdfdae1c55ca985ba9af278f82d604141fc847))

## [0.4.9](https://github.com/getmilpa/admin/compare/v0.4.8...v0.4.9) (2026-08-04)


### Bug Fixes

* **deps:** publica el rango ensanchado de milpa/plugin ([d230064](https://github.com/getmilpa/admin/commit/d2300642a5cf2dbe65d724dbefa921d064bf9f76))

## [0.4.8](https://github.com/getmilpa/admin/compare/v0.4.7...v0.4.8) (2026-08-02)


### Bug Fixes

* widen the milpa/live-tui pin to accept the 0.5 minor ([43c987a](https://github.com/getmilpa/admin/commit/43c987a2f1486a7cd07c42986dfa0bd099b1db93))

## [0.4.7](https://github.com/getmilpa/admin/compare/v0.4.6...v0.4.7) (2026-08-02)


### Bug Fixes

* widen milpa/command and milpa/plugin pins to accept the 0.5/0.8 minors ([7a9e551](https://github.com/getmilpa/admin/commit/7a9e55160ed806fb888643c2d4b011ce0cca9e4c))

## [0.4.6](https://github.com/getmilpa/admin/compare/v0.4.5...v0.4.6) (2026-08-01)


### Bug Fixes

* **deps:** el pin de milpa/console deja de ser una jaula de un minor ([21b9a04](https://github.com/getmilpa/admin/commit/21b9a04cef4002e5b7fbb11adf731174f1c38ffc))

## [0.4.5](https://github.com/getmilpa/admin/compare/v0.4.4...v0.4.5) (2026-08-01)


### Bug Fixes

* **deps:** el pin de milpa/command deja de ser una jaula de un minor ([f9aae17](https://github.com/getmilpa/admin/commit/f9aae17dc886afffcf0548a4fde8fc3498dc444e))

## [0.4.4](https://github.com/getmilpa/admin/compare/v0.4.3...v0.4.4) (2026-08-01)


### Bug Fixes

* **deps:** el pin de milpa/core acepta la linea 0.7 ([ffebc19](https://github.com/getmilpa/admin/commit/ffebc19a854d54a5fcbfa811eefe847b8f9f2a8a))

## [0.4.3](https://github.com/getmilpa/admin/compare/v0.4.2...v0.4.3) (2026-07-31)


### Bug Fixes

* require milpa/console ^0.6 and milpa/live-tui ^0.4 ([638403a](https://github.com/getmilpa/admin/commit/638403ab2167c22df11c51dea0178e70aa218973))

## [0.4.2](https://github.com/getmilpa/admin/compare/v0.4.1...v0.4.2) (2026-07-31)


### Bug Fixes

* the auth-backed HTTP policy now lives in milpa/auth ([f45234e](https://github.com/getmilpa/admin/commit/f45234ea8933a211be79fcd4f56212d5ef962cf4))

## [0.4.1](https://github.com/getmilpa/admin/compare/v0.4.0...v0.4.1) (2026-07-31)


### Bug Fixes

* require milpa/plugin ^0.6 ([5813f50](https://github.com/getmilpa/admin/commit/5813f50d7cc46009099a6ff4f8c6b04d8f223221))
* require milpa/plugin ^0.6 and milpa/console ^0.4.1 ([581ead9](https://github.com/getmilpa/admin/commit/581ead952fd113167c778b1ffaedd2c9de780e00))

## [0.4.0](https://github.com/getmilpa/admin/compare/v0.3.3...v0.4.0) (2026-07-31)


### Features

* publish the auth-backed HTTP policy for operations ([350fb31](https://github.com/getmilpa/admin/commit/350fb3150ba2a3e99cbe32249bc03c6a0555b140))

## [0.3.3](https://github.com/getmilpa/admin/compare/v0.3.2...v0.3.3) (2026-07-31)


### Bug Fixes

* require milpa/plugin ^0.5 and milpa/runtime ^0.7 ([ca3f802](https://github.com/getmilpa/admin/commit/ca3f802d1f5096ad30368b193889b4228e8aad98))

## [0.3.2](https://github.com/getmilpa/admin/compare/v0.3.1...v0.3.2) (2026-07-31)


### Bug Fixes

* require milpa/console ^0.3 ([fa2b3f5](https://github.com/getmilpa/admin/commit/fa2b3f5ac74fa7c2fd5e8158f568f165a111ac8c))

## [0.3.1](https://github.com/getmilpa/admin/compare/v0.3.0...v0.3.1) (2026-07-30)


### Bug Fixes

* require milpa/console ^0.2 so this package installs beside the family ([5811430](https://github.com/getmilpa/admin/commit/5811430ee630f7002be2e200c1c68a720aa8435f))

## [0.3.0](https://github.com/getmilpa/admin/compare/v0.2.2...v0.3.0) (2026-07-30)


### ⚠ BREAKING CHANGES

* the section and state abstraction, and the TUI screen, moved to `milpa/console`. `Milpa\Admin\Section\AdminSection` is now `Milpa\Console\Section\Section`, `AdminSectionProvider` is `SectionProvider`, `AdminTuiScreen` is `ConsoleScreen`, and the contract methods `adminSections()` / `adminSectionStates()` are `sections()` / `sectionStates()`. A plugin contributing admin sections must update its imports and those two method names.

### Features

* the shell moves to milpa/console; admin keeps the web panel ([2c80681](https://github.com/getmilpa/admin/commit/2c80681dc32547dcac18a8a7ddbdfc4228458ef7))

## [0.2.2](https://github.com/getmilpa/admin/compare/v0.2.1...v0.2.2) (2026-07-30)


### Bug Fixes

* catch up with the family's published versions ([d32fd96](https://github.com/getmilpa/admin/commit/d32fd96a08acf402559ebbbb85b4bf50991b675d))

## [0.2.1](https://github.com/getmilpa/admin/compare/v0.2.0...v0.2.1) (2026-07-29)


### Bug Fixes

* state without a menu is still inspectable ([de871b7](https://github.com/getmilpa/admin/commit/de871b729d69b5cf9dcda8d961420941bf2be47e))

## [0.2.0](https://github.com/getmilpa/admin/compare/v0.1.0...v0.2.0) (2026-07-29)


### ⚠ BREAKING CHANGES

* hosts using the Settings section must register a `Milpa\Admin\Contracts\StorageRootSource` in the container (or export `MILPA_ADMIN_SETTINGS_PATH`). Reading or writing settings without either now throws instead of resolving to a path the package invented.

### Features

* the host says where settings live, the package stops guessing ([9efa710](https://github.com/getmilpa/admin/commit/9efa7107191a43511c404f0b80631467eecccd3a))

## 0.1.0 (2026-07-28)


### Features

* milpa/admin initial public release ([1bc6921](https://github.com/getmilpa/admin/commit/1bc6921be571a0bd81d1c41d3fd444bfed6468af))


### Bug Fixes

* declare milpa/live, which this package was using without asking ([ca5c329](https://github.com/getmilpa/admin/commit/ca5c32965bc85875ccca8b0428d578da07ad56d3))


### Miscellaneous Chores

* release 0.1.0 ([5ced033](https://github.com/getmilpa/admin/commit/5ced033cf80d566aa6fd37dbcd5b19f35494526b))
