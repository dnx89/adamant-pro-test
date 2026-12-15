import { NavLink, Navigate, Route, Routes } from 'react-router-dom'
import { EstimatePage } from './pages/EstimatePage'
import { WorksPage } from './pages/WorksPage'

export default function App() {
  return (
    <>
      <nav>
        <NavLink to="/estimate">Кошторис</NavLink>
        <NavLink to="/works">Роботи</NavLink>
      </nav>
      <main>
        <Routes>
          <Route path="/" element={<Navigate to="/estimate" replace />} />
          <Route path="/estimate" element={<EstimatePage />} />
          <Route path="/works" element={<WorksPage />} />
        </Routes>
      </main>
    </>
  )
}
