/**
 * The databases and pipeline systems the orbit shows.
 *
 * Every mark is downloaded into `public/stack` from the official Devicon set,
 * so the landing page never depends on a CDN at runtime and an icon can never
 * 404 into a broken-image glyph. `glow` is the brand accent used for the hover
 * halo; `invert` flips marks that are dark by default when the page is in dark
 * mode.
 *
 * @typedef {object} TechStackItem
 * @property {string} name       Short label printed under the mark.
 * @property {string} fullName   Name used by the hover/focus pill.
 * @property {string} role       One-line description of its job in a pipeline.
 * @property {string} icon       Public path to the downloaded SVG.
 * @property {string} glow       Brand colour for the hover halo.
 * @property {boolean} [invert]  Render the mark light for dark backgrounds.
 */

/** @type {TechStackItem[]} */
export const techStack = [
    {
        name: 'PostgreSQL',
        fullName: 'PostgreSQL',
        role: 'Relational database',
        icon: '/stack/postgresql.svg',
        glow: '#336791',
    },
    {
        name: 'Kafka',
        fullName: 'Apache Kafka',
        role: 'Real-time event streaming',
        icon: '/stack/kafka.svg',
        glow: '#e9694f',
        invert: true,
    },
    {
        name: 'Airflow',
        fullName: 'Apache Airflow',
        role: 'Workflow orchestration',
        icon: '/stack/airflow.svg',
        glow: '#017cee',
    },
    {
        name: 'Spark',
        fullName: 'Apache Spark',
        role: 'Big data processing',
        icon: '/stack/spark.svg',
        glow: '#e25a1c',
    },
    {
        name: 'MongoDB',
        fullName: 'MongoDB',
        role: 'NoSQL document database',
        icon: '/stack/mongodb.svg',
        glow: '#47a248',
    },
    {
        name: 'Redis',
        fullName: 'Redis',
        role: 'In-memory cache',
        icon: '/stack/redis.svg',
        glow: '#dc382d',
    },
    {
        name: 'BigQuery',
        fullName: 'Google BigQuery',
        role: 'Cloud data warehouse',
        icon: '/stack/googlecloud.svg',
        glow: '#4285f4',
    },
    {
        name: 'Elasticsearch',
        fullName: 'Elasticsearch',
        role: 'Search & analytics',
        icon: '/stack/elasticsearch.svg',
        glow: '#005571',
    },
    {
        name: 'Docker',
        fullName: 'Docker',
        role: 'Pipeline containerization',
        icon: '/stack/docker.svg',
        glow: '#2496ed',
    },
    {
        name: 'Python',
        fullName: 'Python',
        role: 'Data transformation',
        icon: '/stack/python.svg',
        glow: '#ffd43b',
    },
];
