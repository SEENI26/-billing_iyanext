import { render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { expect, it } from 'vitest'
import { Avatar, DataList, type FieldDefinition } from './index'

const field = (key: string, more: Partial<FieldDefinition> = {}): FieldDefinition => ({
  id: 1, entity: 'product', key, type: 'text', label: key, label_ta: key, options: null, rules: null, unit: null, is_required: false, is_locked: false, is_searchable: false, show_in_list: true, ...more,
})
const size = { options: [{ value: 's', label: 'Small', label_ta: 'சிறியது' }], type: 'select' as const }

it('shows the list fields, written for people, and a link to each record', () => {
  render(<MemoryRouter><DataList label="Products" href={(row) => `/products/${row.id}`} fields={[field('name'), field('size', size), field('price', { type: 'decimal', unit: '₹' }), field('secret', { show_in_list: false })]}
    rows={[{ id: 7, values: { name: 'Cone', size: 's', price: '1250.0000', secret: 'hidden' } }]} extra={[{ key: 'stock', label: 'Stock', render: () => 'Low' }]} /></MemoryRouter>)
  const row = screen.getAllByRole('row')[1]!
  expect(within(row).getByRole('link', { name: 'Cone' })).toHaveAttribute('href', '/products/7')
  expect(row).toHaveTextContent('Small')
  expect(row).toHaveTextContent('₹1,250.00')
  expect(row).toHaveTextContent('Low')
  expect(screen.queryByText('hidden')).toBeNull()
  expect(screen.getAllByRole('columnheader').map((c) => c.textContent)).toEqual(['name', 'size', 'price', 'Stock'])
})

it('puts a picture beside the name without changing what the link is called', () => {
  render(<MemoryRouter><DataList label="Customers" href={(row) => `/customers/${row.id}`} fields={[field('name')]} rows={[{ id: 3, values: { name: 'கோவை ஸ்டோர்' } }]} lead={() => <Avatar name="கோவை ஸ்டோர்" />} /></MemoryRouter>)
  expect(screen.getByRole('link')).toHaveAccessibleName('கோவை ஸ்டோர்')
  // A whole Tamil letter, not its first half.
  expect(screen.getByText('கோ')).toBeInTheDocument()
})
