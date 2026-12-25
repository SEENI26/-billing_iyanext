import { act, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import { ApiError, DynamicForm, type FieldDefinition, type FieldType, setLanguage } from './index'

let id = 0
const field = (key: string, type: FieldType, more: Partial<FieldDefinition> = {}): FieldDefinition => ({
  id: ++id, entity: 'product', key, type, label: key, label_ta: `${key}-ta`, options: null, rules: null, unit: null, is_required: false, is_locked: false, is_searchable: false, show_in_list: false, ...more,
})
const options = ['a', 'b'].map((value) => ({ value, label: `Choice ${value}`, label_ta: `தேர்வு ${value}` }))
const save = () => userEvent.click(screen.getByRole('button', { name: 'Save' }))

it('draws and collects all seven kinds of field', async () => {
  const onSubmit = vi.fn()
  render(<DynamicForm onSubmit={onSubmit} fields={[field('text', 'text'), field('count', 'number'), field('price', 'decimal', { unit: '₹' }), field('expiry', 'date'), field('returnable', 'boolean'), field('one', 'select', { options }), field('many', 'multiselect', { options })]} />)

  await userEvent.type(screen.getByLabelText(/^text/), 'Bolt')
  await userEvent.type(screen.getByLabelText(/^count/), '12')
  await userEvent.type(screen.getByLabelText(/price \(₹\)/), '10.10')
  await userEvent.type(screen.getByLabelText(/^expiry/), '2027-01-31')
  await userEvent.click(screen.getByRole('switch', { name: 'returnable' }))
  await userEvent.selectOptions(screen.getByLabelText(/^one/), 'b')
  await userEvent.click(screen.getByRole('checkbox', { name: 'Choice a' }))
  await save()

  await waitFor(() => expect(onSubmit).toHaveBeenCalledWith({ text: 'Bolt', count: 12, price: '10.10', expiry: '2027-01-31', returnable: true, one: 'b', many: ['a'] }))
})

it('insists on required fields and checks numbers, and lets optional ones be empty', async () => {
  const onSubmit = vi.fn()
  render(<DynamicForm onSubmit={onSubmit} fields={[field('imei', 'text', { is_required: true }), field('months', 'number', { rules: { max: 60 } }), field('note', 'text')]} />)
  await userEvent.type(screen.getByLabelText(/^months/), '61')
  await save()
  expect(await screen.findByText('Fill this in')).toBeVisible()
  expect(screen.getByText('Enter 60 or less')).toBeVisible()
  expect(onSubmit).not.toHaveBeenCalled()

  await userEvent.clear(screen.getByLabelText(/^months/))
  await userEvent.type(screen.getByLabelText(/^imei/), '35')
  await save()
  await waitFor(() => expect(onSubmit).toHaveBeenCalledWith({ imei: '35', months: null, note: null }))
})

it('shows only the fields it is given, in Tamil when Tamil is chosen', async () => {
  render(<DynamicForm fields={[field('size', 'select', { options })]} readOnly />)
  await act(() => setLanguage('ta'))
  expect(screen.getByLabelText(/^size-ta/)).toBeDisabled()
  expect(screen.getByRole('option', { name: 'தேர்வு a' })).toBeInTheDocument()
  expect(screen.getAllByRole('combobox')).toHaveLength(1)
})

it('puts a complaint from the server beside its field and anything else at the top', async () => {
  const onSubmit = vi.fn().mockRejectedValue(new ApiError('No', 422, 'validation_failed', { sku: ['Already used'], other: ['Limit reached'] }))
  render(<DynamicForm onSubmit={onSubmit} fields={[field('sku', 'text')]} />)
  await save()
  expect(await screen.findByText('Limit reached')).toBeVisible()
  expect(screen.getByLabelText(/^sku/)).toHaveAccessibleDescription('Already used')
})

it('suggests what is already in use without insisting on it', async () => {
  const onSubmit = vi.fn()
  render(<DynamicForm onSubmit={onSubmit} suggestions={{ brand: ['Camlin', 'Natraj'] }} fields={[field('brand', 'text')]} />)
  const box = screen.getByRole('combobox', { name: /^brand/ })
  expect([...(box as HTMLInputElement).list!.options].map((o) => o.value)).toEqual(['Camlin', 'Natraj'])
  await userEvent.type(box, 'Doms')
  await save()
  await waitFor(() => expect(onSubmit).toHaveBeenCalledWith({ brand: 'Doms' }))
})

it('leaves omitted fields out of the form and of what is sent', async () => {
  const onSubmit = vi.fn()
  render(<DynamicForm onSubmit={onSubmit} omit={['opening']} fields={[field('name', 'text'), field('opening', 'decimal')]} />)
  expect(screen.queryByLabelText(/opening/)).toBeNull()
  await userEvent.type(screen.getByLabelText(/^name/), 'Rice')
  await save()
  await waitFor(() => expect(onSubmit).toHaveBeenCalledWith({ name: 'Rice' }))
})

it('fills one field from another, and offers a second way to save', async () => {
  const [onSubmit, another] = [vi.fn(), vi.fn()]
  render(<DynamicForm onSubmit={onSubmit} second={{ label: 'Save and add another', onSubmit: another }} derive={(key, value) => (key === 'tax' && value.startsWith('33') ? { state: 'b' } : undefined)} fields={[field('tax', 'text'), field('state', 'select', { options })]} />)
  await userEvent.type(screen.getByLabelText(/^tax/), '33')
  expect(screen.getByLabelText(/^state/)).toHaveValue('b')
  await userEvent.click(screen.getByRole('button', { name: 'Save and add another' }))
  await waitFor(() => expect(another).toHaveBeenCalledWith({ tax: '33', state: 'b' }))
  expect(onSubmit).not.toHaveBeenCalled()
})

it('groups fields under headings, and keeps one that no group names under "More"', async () => {
  const onSubmit = vi.fn()
  render(<DynamicForm onSubmit={onSubmit} sections={[{ title: 'Price', keys: ['price'] }, { title: 'Stock', keys: ['minimum'] }, { title: 'Basics', keys: ['name'] }]} fields={[field('name', 'text'), field('price', 'text'), field('rack', 'text')]} />)
  expect(screen.getAllByRole('heading').map((h) => h.textContent)).toEqual(['Price', 'Basics', 'More'])
  await userEvent.type(screen.getByLabelText(/^rack/), 'B4')
  await save()
  await waitFor(() => expect(onSubmit).toHaveBeenCalledWith({ name: null, price: null, rack: 'B4' }))
})
