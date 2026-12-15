# Staff font provenance

All listed faces use the SIL Open Font License 1.1. Inter WOFF2 files came from the supplied staff console reference. Their embedded version identifies the upstream revision. The shared theme bundles Montserrat as the staff default and makes it available to customer routes. Inter remains a staff fallback for scripts Montserrat does not cover. System fonts come from the device.

| File | Embedded version | Source and license | SHA-256 |
|---|---|---|---|
| `inter-cyrillic-ext.woff2` | Version 4.001;git-66647c0bb | [Inter upstream revision](https://github.com/rsms/inter/tree/66647c0bb) · [OFL](../../resources/fonts/Inter-OFL.txt) | `5c1368cd7e58bef125af1148b03939442a276e2d030c1482bd4515bd85f09e00` |
| `inter-cyrillic.woff2` | Version 4.001;git-66647c0bb | [Inter upstream revision](https://github.com/rsms/inter/tree/66647c0bb) · [OFL](../../resources/fonts/Inter-OFL.txt) | `b79dfca183e19e3577c90b4add05baa6a75716d5e58bf61af6630a7412f57602` |
| `inter-greek-ext.woff2` | Version 4.001;git-66647c0bb | [Inter upstream revision](https://github.com/rsms/inter/tree/66647c0bb) · [OFL](../../resources/fonts/Inter-OFL.txt) | `5f0b6a188c6e7e0be0dae66440ebf35e9d2bb44975c087ca94031d43a97dbdbc` |
| `inter-greek.woff2` | Version 4.001;git-66647c0bb | [Inter upstream revision](https://github.com/rsms/inter/tree/66647c0bb) · [OFL](../../resources/fonts/Inter-OFL.txt) | `1932849ebef7791733ea0d5c776682404405972ca981bb307652585224b8d3c0` |
| `inter-latin-ext.woff2` | Version 4.001;git-66647c0bb | [Inter upstream revision](https://github.com/rsms/inter/tree/66647c0bb) · [OFL](../../resources/fonts/Inter-OFL.txt) | `67278d9f80ca49fbd23c1be15a0e541eb8fd4480ef4b48a4594ee48cf181039b` |
| `inter-latin.woff2` | Version 4.001;git-66647c0bb | [Inter upstream revision](https://github.com/rsms/inter/tree/66647c0bb) · [OFL](../../resources/fonts/Inter-OFL.txt) | `b7d69bafd0704aab5f420a560e89d7d1d9794670d298c0f9c643313cc15fbe38` |
| `inter-vietnamese.woff2` | Version 4.001;git-66647c0bb | [Inter upstream revision](https://github.com/rsms/inter/tree/66647c0bb) · [OFL](../../resources/fonts/Inter-OFL.txt) | `aa031584c23259a29684cd3a10827d44864fbcf3e1d60752e967ae296752a0dc` |
| `NotoSansTamil-tamil.woff2` | Version 2.004 | [Pinned Google Fonts source](https://github.com/google/fonts/tree/8b0a1d0f5983c89bc2b93f1b5fb55f9e252744b5/ofl/notosanstamil) · [OFL](../../resources/fonts/noto-sans-tamil/OFL.txt) | `703d51a784530c92157d3e1d9412bd0c0844fb0404a9defdba760e7a0b8cbdd1` |
| `montserrat-cyrillic-ext-wght-normal.woff2` | Version 9.000 | [Fontsource 5.3.1 package and OFL](https://www.npmjs.com/package/@fontsource-variable/montserrat/v/5.3.1) | `0f7f5f2fbb4eae126790fe6f01659ab3ee0806e8038a941908e893020569f51a` |
| `montserrat-cyrillic-wght-normal.woff2` | Version 9.000 | [Fontsource 5.3.1 package and OFL](https://www.npmjs.com/package/@fontsource-variable/montserrat/v/5.3.1) | `a187b077090fe8ae3fd2d7496aabbeae604819c718a282e0afc92df72b450766` |
| `montserrat-latin-ext-wght-normal.woff2` | Version 9.000 | [Fontsource 5.3.1 package and OFL](https://www.npmjs.com/package/@fontsource-variable/montserrat/v/5.3.1) | `54d9a78b7ff60b689ad9f3017ffac8547b5d871afec733f6c1c3ae36577ee504` |
| `montserrat-latin-wght-normal.woff2` | Version 9.000 | [Fontsource 5.3.1 package and OFL](https://www.npmjs.com/package/@fontsource-variable/montserrat/v/5.3.1) | `06b16db7a969135d48d38c49183be7fb88d4452e2a3011957c7851941f4e4879` |
| `montserrat-vietnamese-wght-normal.woff2` | Version 9.000 | [Fontsource 5.3.1 package and OFL](https://www.npmjs.com/package/@fontsource-variable/montserrat/v/5.3.1) | `26b2403f995ed65fb49037a6498c074d3ec3c36031a69fc368c4c2180e2c01fa` |

The Tamil subset retains the original version metadata, variable axes and shaping tables. Vite shares it across staff routes. The face declares `U+0B80-0BFF`, `U+200C`, `U+200D`, and `U+25CC`.

```sh
uvx --from 'fonttools[woff]' pyftsubset NotoSansTamil.ttf --unicodes=U+0B80-0BFF,U+200C,U+200D,U+25CC --flavor=woff2 --layout-features='*' --output-file=NotoSansTamil-tamil.woff2
```
