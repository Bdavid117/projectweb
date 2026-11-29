// Usuarios sembrados con los que se abren las sesiones de las pruebas E2E (ver auth.setup.js).
export const SESSIONS = {
    coordinacion: 'coordinacion@unal.edu.co',
    // Carlos Pineda: asesor de la práctica sembrada de Juan.
    asesor: 'profesor2@unal.edu.co',
    // María Londoño: directora del trabajo de grado sembrado de Juan.
    directora: 'profesor@unal.edu.co',
    estudiante: 'estudiante@unal.edu.co',
};

export const sessionFile = (role) => `playwright/.auth/${role}.json`;
