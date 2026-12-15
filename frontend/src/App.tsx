import { NavLink, Navigate, Route, Routes } from 'react-router-dom'
import { EstimatePage } from './pages/EstimatePage'

export default function App() {
  return (
    <>
      <nav>
        <NavLink to="/estimate">Кошторис</NavLink>
      </nav>
      <main>
        <Routes>
          <Route path="/" element={<Navigate to="/estimate" replace />} />
          <Route path="/estimate" element={<EstimatePage />} />
        </Routes>
      </main>
    </>
  )
}
