import { useState } from 'react'
import { fireEvent, render, screen, within } from '@testing-library/react'
import { expect, it, vi } from 'vitest'
import Modal from './Modal.jsx'

it('names the dialog and moves keyboard focus inside when opened', () => {
  render(<Modal open title="Review request" subtitle="Request 12"><input aria-label="Review notes" /></Modal>)
  const dialog = screen.getByRole('dialog', { name: 'Review request' })
  expect(dialog.contains(document.activeElement)).toBe(true)
  expect(document.getElementById(dialog.getAttribute('aria-describedby')).textContent).toBe('Request 12')
})

it('wraps Tab and Shift+Tab within the dialog, excluding disabled controls and the backdrop', () => {
  render(<Modal open title="Review request"><input aria-label="Notes" /><button disabled>Unavailable</button><button>Save review</button></Modal>)
  const first = screen.getByRole('button', { name: 'Close', exact: true })
  const last = screen.getByRole('button', { name: 'Save review' })
  last.focus()
  fireEvent.keyDown(last, { key: 'Tab' })
  expect(document.activeElement).toBe(first)
  fireEvent.keyDown(first, { key: 'Tab', shiftKey: true })
  expect(document.activeElement).toBe(last)
})

it('restores focus to the opener after Escape closes the dialog', () => {
  function Review() {
    const [open, setOpen] = useState(false)
    return <><button onClick={() => setOpen(true)}>Review</button><Modal open={open} title="Review request" onClose={() => setOpen(false)}><input aria-label="Notes" /></Modal></>
  }
  render(<Review />)
  const opener = screen.getByRole('button', { name: 'Review', exact: true })
  opener.focus()
  fireEvent.click(opener)
  fireEvent.keyDown(document.activeElement, { key: 'Escape' })
  expect(screen.queryByRole('dialog')).toBeNull()
  expect(document.activeElement).toBe(opener)
})

it('keeps an edited field focused across parent rerenders', () => {
  const view = render(<Modal open title="Review request" onClose={() => {}}><input aria-label="Notes" /></Modal>)
  const notes = screen.getByRole('textbox')
  notes.focus()
  view.rerender(<Modal open title="Review request" onClose={() => {}}><input aria-label="Notes" /></Modal>)
  expect(document.activeElement).toBe(notes)
})

it('sends Escape only to the top dialog and restores its parent focus', () => {
  const outerClose = vi.fn()
  function Review() {
    const [inner, setInner] = useState(false)
    return <Modal open title="Request" onClose={outerClose}><button onClick={() => setInner(true)}>Confirm action</button><Modal open={inner} title="Confirm" onClose={() => setInner(false)}><p>Confirm reviewed action.</p></Modal></Modal>
  }
  render(<Review />)
  const opener = screen.getByRole('button', { name: 'Confirm action' })
  opener.focus()
  fireEvent.click(opener)
  const inner = screen.getByRole('dialog', { name: 'Confirm' })
  fireEvent.keyDown(within(inner).getByRole('button', { name: 'Close', exact: true }), { key: 'Escape' })
  expect(screen.queryByRole('dialog', { name: 'Confirm' })).toBeNull()
  expect(outerClose).not.toHaveBeenCalled()
  expect(document.activeElement).toBe(opener)
})
