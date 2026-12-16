import { BottomTabBar, type BottomTabBarProps } from '@react-navigation/bottom-tabs'
import { StyleSheet, type ViewStyle } from 'react-native'

const visibleTabs = ['DashboardTab', 'ServicesTab', 'RequestsTab', 'ProfileTab']

/** Filter the layout as well as the buttons; nested service stacks stay mounted. */
export function OperationalTabBar(props: BottomTabBarProps) {
  const active = props.state.routes[props.state.index]
  const activeStyle = StyleSheet.flatten(props.descriptors[active.key].options.tabBarStyle) as ViewStyle | undefined
  if (activeStyle?.display === 'none') return null
  const routes = props.state.routes.filter(route => visibleTabs.includes(route.name))
  const activeName = visibleTabs.includes(active.name) ? active.name : 'RequestsTab'
  const state = {...props.state, routes, index: routes.findIndex(route => route.name === activeName)}
  return <BottomTabBar {...props} state={state}/>
}
