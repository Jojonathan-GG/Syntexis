import ActivityFeed from './ActivityFeed.vue';
import Anomaly from './Anomaly.vue';
import Chart from './Chart.vue';
import Container from './Container.vue';
import Control from './Control.vue';
import Freshness from './Freshness.vue';
import List from './List.vue';
import Metric from './Metric.vue';
import RunVolume from './RunVolume.vue';
import Section from './Section.vue';
import Stats from './Stats.vue';
import Table from './Table.vue';
import Text from './Text.vue';
import Unavailable from './Unavailable.vue';

/**
 * The client half of the catalog. A component that is absent here renders
 * nothing, which is what a browser on an older catalog does with a node it
 * does not know.
 */
export default {
    container: Container,
    section: Section,
    text: Text,
    metric: Metric,
    chart: Chart,
    table: Table,
    list: List,
    freshness: Freshness,
    stats: Stats,
    run_volume: RunVolume,
    anomaly: Anomaly,
    activity_feed: ActivityFeed,
    control: Control,
    unavailable: Unavailable,
};
