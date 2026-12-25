import { Outlet } from 'react-router-dom'
import { Editor } from 'pages'
import AuthGate from 'components/AuthGate'

import { Unauthorized, NotFound } from './pages/Errors'
import { Responses } from 'pages/Responses/Responses'
import { SharingPanel } from 'pages/SharingPanel/SharingPanel'
import { EditorContextController, SurveyWorkspace } from 'components'
import {
  DemoPermissionsProvider,
  PermissionsProvider,
} from 'providers/PermissionsProvider'
import { TopBar } from 'components/TopBar'
import { useAppState, useAuthCheck } from 'hooks'
import { STATES } from 'helpers'

const RootLayout = () => {
  const [topbarConfig] = useAppState(STATES.TOPBAR_CONFIG)
  const { isConfirmed, isRechecking } = useAuthCheck()

  return (
    <>
      {/* Only hidden while the login is checked again, like the editor in
          AuthGate: unmounting it would discard its input */}
      {(isConfirmed || isRechecking) && topbarConfig && (
        <div style={{ display: isConfirmed ? 'contents' : 'none' }}>
          <TopBar {...topbarConfig} />
        </div>
      )}
      <Outlet />
    </>
  )
}

const routes = [
  {
    element: <RootLayout />,
    children: [
      // Demo mode exposes a bare /survey route without a surveyId — only included when REACT_APP_DEMO_MODE=true
      ...(process.env.REACT_APP_DEMO_MODE === 'true'
        ? [
            {
              path: '/survey',
              element: (
                <AuthGate>
                  <DemoPermissionsProvider>
                    <Editor />
                  </DemoPermissionsProvider>
                </AuthGate>
              ),
            },
          ]
        : []),
      {
        path: '/responses/:surveyId/:panel?/:menu?',
        element: (
          <AuthGate>
            <PermissionsProvider>
              <Responses />
            </PermissionsProvider>
          </AuthGate>
        ),
      },
      {
        path: '/survey/:surveyId/:panel?/:menu?',
        element: (
          <AuthGate>
            <PermissionsProvider>
              <SurveyWorkspace>
                <EditorContextController>
                  <Outlet />
                  <Editor />
                </EditorContextController>
              </SurveyWorkspace>
            </PermissionsProvider>
          </AuthGate>
        ),
      },
      {
        path: '/sharing/:surveyId/:panel?/:menu?',
        element: (
          <AuthGate>
            <PermissionsProvider>
              <SurveyWorkspace>
                <SharingPanel />
              </SurveyWorkspace>
            </PermissionsProvider>
          </AuthGate>
        ),
      },
      {
        path: '/401',
        element: <Unauthorized />,
      },
      {
        path: '/404',
        element: <NotFound />,
      },
      {
        path: '*',
        element: <NotFound />,
      },
    ],
  },
]

export default routes
