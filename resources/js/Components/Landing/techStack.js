/**
 * The systems Syntexis connects to, as shown in the orbit.
 *
 * The `slug` resolves a mark from `brandmarks.js`, so the orbit and the
 * connector strip above it always show the same list. `glow` is the brand
 * accent used for the mark and its hover halo; `mono` marks brands whose
 * official colour is black and would disappear on the dark surface.
 *
 * @typedef {object} TechStackItem
 * @property {string} name       Short label printed under the mark.
 * @property {string} fullName   Name used by the hover/focus pill.
 * @property {string} role       One-line description of how it fits a pipeline.
 * @property {string} slug       Key into `brandmarks`.
 * @property {string} glow       Brand colour for the mark and hover halo.
 * @property {boolean} [mono]    Paint with the theme ink instead of `glow`.
 */

/** @type {TechStackItem[]} */
export const techStack = [
    {
        name: 'Stripe',
        fullName: 'Stripe',
        role: 'Payments and subscriptions',
        slug: 'stripe',
        glow: '#635bff',
    },
    {
        name: 'PostgreSQL',
        fullName: 'PostgreSQL',
        role: 'Relational database',
        slug: 'postgresql',
        glow: '#4169e1',
    },
    {
        name: 'MySQL',
        fullName: 'MySQL',
        role: 'Relational database',
        slug: 'mysql',
        glow: '#4479a1',
    },
    {
        name: 'Snowflake',
        fullName: 'Snowflake',
        role: 'Cloud data warehouse',
        slug: 'snowflake',
        glow: '#29b5e8',
    },
    {
        name: 'BigQuery',
        fullName: 'Google BigQuery',
        role: 'Cloud data warehouse',
        slug: 'googlebigquery',
        glow: '#4285f4',
    },
    {
        name: 'Looker',
        fullName: 'Looker',
        role: 'BI and analytics',
        slug: 'looker',
        glow: '#5c5cff',
    },
    {
        name: 'HubSpot',
        fullName: 'HubSpot',
        role: 'CRM and marketing',
        slug: 'hubspot',
        glow: '#ff7a59',
    },
    {
        name: 'Airtable',
        fullName: 'Airtable',
        role: 'Collaborative database',
        slug: 'airtable',
        glow: '#18bfff',
    },
    {
        name: 'Notion',
        fullName: 'Notion',
        role: 'Docs and databases',
        slug: 'notion',
        glow: '#111111',
        mono: true,
    },
];
