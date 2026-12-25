import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it, vi } from 'vitest'
import { Picker } from './index'

const items = [{ id: 1, name: 'Red pen', code: '111' }, { id: 2, name: 'Blue pen', code: '222' }]
const setup = () => {
  const onPick = vi.fn()
  const search = vi.fn(async (q: string) => items.filter((i) => i.name.toLowerCase().includes(q) || i.code === q))
  render(<Picker label="Product" search={search} onPick={onPick} name={(i) => i.name} exact={(i, q) => i.code === q} />)
  return { onPick, search, box: screen.getByRole('combobox', { name: 'Product' }) }
}

it('finds and picks with the keyboard alone', async () => {
  const { onPick, box } = setup()
  await userEvent.type(box, 'pen')
  expect(await screen.findAllByRole('option')).toHaveLength(2)
  await userEvent.keyboard('{ArrowDown}{Enter}')
  expect(onPick).toHaveBeenCalledWith(items[1])
  expect(box).toHaveValue('')
})

it('takes a scanned code at once, but never guesses between several', async () => {
  const { onPick, box } = setup()
  await userEvent.type(box, '222{Enter}')
  await waitFor(() => expect(onPick).toHaveBeenCalledWith(items[1]))
  onPick.mockClear()
  await userEvent.type(box, 'pen{Enter}')
  expect(await screen.findAllByRole('option')).toHaveLength(2)
  expect(onPick).not.toHaveBeenCalled()
})

it('says when nothing is found', async () => {
  const { box } = setup()
  await userEvent.type(box, 'chalk')
  expect(await screen.findByText('Nothing matches.')).toBeVisible()
})
