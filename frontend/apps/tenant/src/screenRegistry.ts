import { type ComponentType, lazy, type LazyExoticComponent } from 'react'

interface Screen { path: string; component: LazyExoticComponent<ComponentType>; /** Has pages of its own below its address. */ nested?: true }

/** Screens that exist. The server decides which of them a business sees; one it names that is not here is left out of the menu. */
export const screenRegistry: Record<string, Screen> = {
  products: { path: '/products', nested: true, component: lazy(() => import('./screens/products/Products')) },
  stock: { path: '/stock', nested: true, component: lazy(() => import('./screens/stock/Stock')) },
  customers: { path: '/customers', nested: true, component: lazy(() => import('./screens/parties/Parties').then((m) => ({ default: m.Customers }))) },
  suppliers: { path: '/suppliers', nested: true, component: lazy(() => import('./screens/parties/Parties').then((m) => ({ default: m.Suppliers }))) },
  'settings.business': { path: '/settings/business', component: lazy(() => import('./screens/settings/Business')) },
  'settings.modules': { path: '/settings/modules', component: lazy(() => import('./screens/settings/Modules')) },
  'settings.fields': { path: '/settings/fields', component: lazy(() => import('./screens/settings/Fields')) },
  'settings.invoice': { path: '/settings/invoice', component: lazy(() => import('./screens/settings/Invoice')) },
  'settings.users': { path: '/settings/users', component: lazy(() => import('./screens/settings/Users')) },
  'settings.activity': { path: '/settings/activity', component: lazy(() => import('./screens/settings/Activity')) },
}

export const visibleMenu = <T extends { screen: string }>(menu: T[]) => menu.filter((entry) => entry.screen in screenRegistry)
