import { createInertiaApp } from '@inertiajs/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { createRoot } from 'react-dom/client'
import '@fontsource-variable/inter'
import '../css/app.css'
import Workspace from './workspace'
import Login from './login'

const client = new QueryClient({
    defaultOptions: { queries: { retry: false, staleTime: 2_000, refetchOnWindowFocus: true } },
})

void createInertiaApp({
    title: (title) => `${title} · AgentCore AI`,
    resolve: (name) => ({ Workspace, Login })[name]!,
    setup({ el, App, props }) {
        createRoot(el).render(<QueryClientProvider client={client}><App {...props} /></QueryClientProvider>)
    },
})
