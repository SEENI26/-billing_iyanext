import { Armchair, Ban, Settings, TriangleAlert, ArrowRightLeft, Bike, Boxes, Car, ChartColumn, Circle, ClipboardList, FileText, FlaskConical, Gift, Hammer, History, House, IceCreamBowl, Layers, List, Package, PawPrint, Pencil, Pill, Receipt, Route, Shield, Shirt, ShoppingBasket, ShoppingCart, SlidersHorizontal, Smartphone, Sparkles, Store, Sun, Trash2, Truck, UserCog, UserRound, Users, Wallet, Warehouse, Wrench, Zap, type LucideIcon } from 'lucide-react'

/** Names the server may send for menus and industries. */
export const ICONS: Record<string, LucideIcon> = {
  home: House, package: Package, boxes: Boxes, users: Users, truck: Truck, 'shopping-cart': ShoppingCart, receipt: Receipt, wallet: Wallet, chart: ChartColumn,
  'user-cog': UserCog, user: UserRound, history: History, list: List, layers: Layers, store: Store, 'file-text': FileText, shield: Shield, zap: Zap, gift: Gift, sparkles: Sparkles,
  trash: Trash2, flask: FlaskConical, wrench: Wrench, clipboard: ClipboardList, arrows: ArrowRightLeft, route: Route, basket: ShoppingBasket, cart: ShoppingCart,
  pencil: Pencil, sun: Sun, 'ice-cream': IceCreamBowl, bike: Bike, car: Car, smartphone: Smartphone, pill: Pill, warehouse: Warehouse, hammer: Hammer, shirt: Shirt,
  armchair: Armchair, sliders: SlidersHorizontal, 'paw-print': PawPrint, settings: Settings, alert: TriangleAlert, ban: Ban,
}

export function Icon({ name, size = 20 }: { name: string; size?: number }) {
  const Drawing = ICONS[name] ?? Circle
  return <Drawing size={size} strokeWidth={1.75} aria-hidden className="shrink-0" />
}
