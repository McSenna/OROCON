import ServiceAnalytics from './ServiceAnalytics.jsx'
import DashboardNotices from './DashboardNotices.jsx'
import DashboardOperations from './DashboardOperations.jsx'
/** Same route, server aggregates rather than totals from downloaded lists. */
export default function Dashboard() {
  return <ServiceAnalytics autoLoad overview title="OroConnect Dashboard"><DashboardOperations /><DashboardNotices /></ServiceAnalytics>
}
