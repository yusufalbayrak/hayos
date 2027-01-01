import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import { AppProviders } from '@/app/providers'
import { AppRouter } from '@/app/router'

const root = document.getElementById('hayos-app')
if (root) {
  createRoot(root).render(<StrictMode><AppProviders><AppRouter /></AppProviders></StrictMode>)
}
